<?php
/** Dedicated HelpCenter agent accounts and isolated agent workspace. */
if (!defined('ABSPATH')) exit;
class HC_Agent_Portal {
    public static function register() {
        add_rewrite_rule('^helpcenter/agent/?$', 'index.php?hc_page=agent-portal', 'top');
        add_rewrite_rule('^helpcenter/agent/login/?$', 'index.php?hc_page=agent-login', 'top');
        add_rewrite_rule('^helpcenter/agent/forgot-password/?$', 'index.php?hc_page=agent-forgot', 'top');
        add_rewrite_rule('^helpcenter/agent/reset-password/?$', 'index.php?hc_page=agent-reset', 'top');
        // Stable, refresh-safe URLs for the agent workspace's client-side pages.
        add_rewrite_rule('^support-agent/ticket/([0-9]+)/?$', 'index.php?hc_page=agent-portal&hc_agent_ticket=$matches[1]', 'top');
        add_rewrite_rule('^support-agent/queue/(assigned|closed|created)/?$', 'index.php?hc_page=agent-portal&hc_agent_tab=$matches[1]', 'top');
        add_rewrite_rule('^support-agent/search/?$', 'index.php?hc_page=agent-portal&hc_agent_view=search', 'top');
        add_rewrite_rule('^support-agent/profile/?$', 'index.php?hc_page=agent-portal&hc_agent_view=profile', 'top');
        add_rewrite_rule('^support-agent/?$', 'index.php?hc_page=agent-portal', 'top');
        add_filter('query_vars', function ($vars) {
            foreach (array('hc_agent_ticket','hc_agent_tab','hc_agent_view') as $query_var) {
                if (!in_array($query_var, $vars, true)) $vars[] = $query_var;
            }
            return $vars;
        });
        add_rewrite_rule('^support-agent/login/?$', 'index.php?hc_page=agent-login', 'top');
        add_rewrite_rule('^support-agent/forgot-password/?$', 'index.php?hc_page=agent-forgot', 'top');
        add_rewrite_rule('^support-agent/reset-password/?$', 'index.php?hc_page=agent-reset', 'top');
        add_action('init', array(__CLASS__,'ensure_role'), 15);
        add_action('init', array(__CLASS__,'ensure_workspace_tables'), 30);
        add_action('init', array(__CLASS__,'ensure_availability_session_table'), 31);
        add_action('wp_ajax_hc_agent_refresh_nonce', array(__CLASS__,'refresh_nonce'));
        add_action('wp_ajax_hc_agent_workspace_data', array(__CLASS__,'workspace_data'));
        add_action('wp_ajax_hc_agent_profile_data', array(__CLASS__,'profile_data'));
        add_action('wp_ajax_hc_agent_workspace_note', array(__CLASS__,'workspace_note'));
        add_action('wp_ajax_hc_agent_workspace_note_edit', array(__CLASS__,'workspace_note_edit'));
        add_action('wp_ajax_hc_agent_workspace_note_delete', array(__CLASS__,'workspace_note_delete'));
        add_action('wp_ajax_hc_agent_workspace_side_create', array(__CLASS__,'workspace_side_create'));
        add_action('wp_ajax_hc_agent_workspace_side_reply', array(__CLASS__,'workspace_side_reply'));
        add_action('wp_ajax_hc_agent_workspace_side_get', array(__CLASS__,'workspace_side_get'));
        add_action('wp_ajax_hc_agent_workspace_update', array(__CLASS__,'workspace_update'));
        add_action('wp_ajax_hc_agent_hck_ticket', array(__CLASS__,'hck_previous_ticket_detail'));
        add_action('wp_ajax_hc_agent_hck_claim', array(__CLASS__,'hck_previous_ticket_claim'));
        add_action('wp_login', array(__CLASS__,'agent_login_offline'), 20, 2);
        add_action('wp_logout', array(__CLASS__,'agent_logout_offline'), 20);
        // Reconcile product access after WordPress role or current-site capability changes.
        add_action('set_user_role', array(__CLASS__,'handle_user_role_changed'), 99, 3);
        add_action('add_user_role', array(__CLASS__,'handle_user_role_changed'), 99, 2);
        add_action('remove_user_role', array(__CLASS__,'handle_user_role_changed'), 99, 2);
        add_action('added_user_meta', array(__CLASS__,'handle_user_capability_meta_changed'), 99, 4);
        add_action('updated_user_meta', array(__CLASS__,'handle_user_capability_meta_changed'), 99, 4);
        add_action('deleted_user_meta', array(__CLASS__,'handle_user_capability_meta_changed'), 99, 4);
        add_action('hc_agent_access_reconcile', array(__CLASS__,'retry_agent_access_reconcile'));
        add_action('init', array(__CLASS__,'schedule_agent_access_reconcile_retry'), 98);
        add_action('init', array(__CLASS__,'normalize_agent_allowlist_role_grants'), 97);
        // WordPress user removal paths are separate: site deletion, network deletion,
        // and multisite membership removal all need the same support-work release.
        add_action('delete_user', array(__CLASS__,'handle_pre_delete_user'), 10, 3);
        add_action('wpmu_delete_user', array(__CLASS__,'handle_pre_network_delete_user'), 10, 2);
        add_action('remove_user_from_blog', array(__CLASS__,'handle_remove_user_from_blog'), 10, 3);
        add_action('deleted_user', array(__CLASS__,'handle_deleted_user'), 10, 3);
        add_action('hc_agent_cleanup_deleted_accounts', array(__CLASS__,'retry_deleted_agent_cleanup'));
        add_action('init', array(__CLASS__,'schedule_deleted_agent_cleanup_retry'), 99);
        add_action('wp_ajax_hc_agent_directory', array(__CLASS__,'agent_directory'));
        add_action('wp_ajax_hc_agent_bulk_delete', array(__CLASS__,'bulk_delete_agents'));
        add_action('template_redirect', array(__CLASS__,'disable_cache'), -1000);
        add_action('template_redirect', array(__CLASS__,'route'), 0);
        add_filter('redirect_canonical', array(__CLASS__,'disable_support_agent_canonical_redirect'), 10, 2);
        add_action('admin_init', array(__CLASS__,'restrict_agent_admin'));
        add_action('admin_notices', array(__CLASS__,'support_role_admin_notice'));
        add_filter('show_admin_bar', array(__CLASS__,'hide_admin_bar'));
        add_filter('retrieve_password_title', array(__CLASS__,'reset_subject'), 10, 3);
        add_filter('retrieve_password_message', array(__CLASS__,'reset_message'), 10, 4);
        add_action('wp_ajax_hc_agent_create', array(__CLASS__,'create_agent'));
        add_action('wp_ajax_hc_agent_access_save', array(__CLASS__,'save_helpcenter_access'));
        add_action('wp_ajax_hc_agent_generate_password', array(__CLASS__,'generate_password'));
        add_action('wp_ajax_hc_agent_search', array(__CLASS__,'search_agents'));
        add_action('wp_ajax_hc_agent_manage', array(__CLASS__,'manage_agent'));
        add_action('wp_ajax_hc_agent_list', array(__CLASS__,'list_tickets'));
        add_action('wp_ajax_hc_agent_global_search', array(__CLASS__,'global_search'));
        add_action('wp_ajax_hc_agent_live_list', array(__CLASS__,'list_live_conversations'));
        add_action('wp_ajax_hc_agent_live_ticket', array(__CLASS__,'live_ticket_detail'));
        add_action('wp_ajax_hc_agent_live_convert', array(__CLASS__,'convert_live_conversation'));
        add_action('wp_ajax_hc_agent_ticket', array(__CLASS__,'ticket_detail'));
        add_action('wp_ajax_hc_agent_ack_read', array(__CLASS__,'acknowledge_visible_messages'));
        add_action('wp_ajax_hc_agent_title_update', array(__CLASS__,'update_ticket_title'));
        add_action('wp_ajax_hc_agent_send_followup_email', array(__CLASS__,'send_followup_email'));
        add_action('wp_ajax_hc_agent_reply', array(__CLASS__,'reply'));
        add_action('wp_ajax_hc_agent_close', array(__CLASS__,'close'));
        add_action('wp_ajax_hc_agent_claim', array(__CLASS__,'claim'));
        add_action('wp_ajax_hc_agent_presence', array(__CLASS__,'presence'));
        add_action('wp_ajax_hc_agent_text_assist', array(__CLASS__,'text_assist'));
        add_action('wp_ajax_hc_agent_transfer', array(__CLASS__,'transfer'));
        add_action('wp_ajax_hc_agent_summary', array(__CLASS__,'generate_summary'));
        add_action('hc_agent_generate_handover_summary', array(__CLASS__,'generate_handover_summary_job'), 10, 1);
        add_action('hc_agent_generate_ticket_title', array(__CLASS__,'generate_ticket_title_job'), 10, 1);
    }


    /**
     * Quick replies are an administrator-managed agent workspace library.
     * A missing option gets useful starter templates; an explicitly empty
     * saved array means the administrator intentionally disabled templates.
     */
    public static function quick_reply_templates() {
        $templates = get_option('hc_agent_quick_replies', array());
        if (!is_array($templates)) $templates = array();
        $clean = array();
        foreach (array_slice($templates, 0, 40) as $template) {
            $message = is_string($template)
                ? sanitize_textarea_field($template)
                : (is_array($template) ? sanitize_textarea_field($template['message'] ?? '') : '');
            if ($message === '') continue;
            $clean[] = array('message' => $message);
        }
        return $clean;
    }

    public static function save_helpcenter_access() {
        if (!current_user_can('manage_options') || !check_ajax_referer('hc_nonce', 'nonce', false)) {
            wp_send_json_error(array('message' => 'Administrator permission required.'), 403);
        }
        $raw = isset($_POST['agent_ids']) && is_array($_POST['agent_ids']) ? wp_unslash($_POST['agent_ids']) : array();
        $ids = array_values(array_unique(array_filter(array_map('absint', $raw))));
        $allowed = get_users(array(
            'role__in' => array('hc_support_agent','hc_support_manager','administrator','editor','author','shop_manager'),
            'fields' => 'ID',
            'number' => 1000,
        ));
        $ids = array_values(array_intersect($ids, array_map('absint', (array) $allowed)));
        // Preserve the legacy default: when no additional staff account is selected,
        // administrator accounts remain the baseline HelpCenter recipients.
        if (!$ids) {
            $default_admins = get_users(array('role' => 'administrator', 'fields' => 'ID', 'number' => 500));
            $ids = array_map('absint', (array) $default_admins);
        }
        if (!class_exists('HC_Core')) {
            wp_send_json_error(array('message' => 'HelpCenter settings are unavailable.'), 500);
        }
        global $wpdb;
        $settings_table=$wpdb->prefix.'hc_settings';
        $setting_key='hc_ai_support_agent_ids';
        $new_value=implode(',',$ids);

        // Read the previous allow-list before changing it. Removing a custom
        // HelpCenter staff grant must trigger the same durable work-release
        // reconciliation as removing the account's WordPress capability.
        $wpdb->last_error='';
        $previous_raw=$wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM {$settings_table} WHERE setting_key=%s",
            $setting_key
        ));
        if (!empty($wpdb->last_error)) {
            wp_send_json_error(array('message'=>'The current HelpCenter staff eligibility could not be read. No changes were saved.'),500);
        }
        $previous_ids=array_values(array_unique(array_filter(array_map(
            'absint',preg_split('/[,;\\s]+/',(string)$previous_raw)
        ))));

        $wpdb->last_error='';
        if ($previous_raw===null) {
            $saved=$wpdb->insert($settings_table,array(
                'setting_key'=>$setting_key,
                'setting_value'=>$new_value
            ),array('%s','%s'));
        } else {
            $saved=$wpdb->update(
                $settings_table,
                array('setting_value'=>$new_value),
                array('setting_key'=>$setting_key),
                array('%s'),
                array('%s')
            );
        }
        if ($saved===false || !empty($wpdb->last_error)) {
            wp_send_json_error(array('message'=>'HelpCenter staff eligibility could not be saved.'),500);
        }

        $wpdb->last_error='';
        $verified_value=$wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM {$settings_table} WHERE setting_key=%s",
            $setting_key
        ));
        if (!empty($wpdb->last_error) || (string)$verified_value!==$new_value) {
            wp_send_json_error(array('message'=>'The saved HelpCenter staff eligibility could not be verified. Retry the save before relying on the new list.'),500);
        }

        // The settings change is already durable before reconciliation is
        // queued, so the worker can only observe the new permission decision.
        $removed_ids=array_values(array_diff($previous_ids,$ids));
        $queue_failed=array();
        foreach ($removed_ids as $removed_user_id) {
            if (!self::queue_agent_access_reconcile($removed_user_id)) {
                $queue_failed[]=(int)$removed_user_id;
            }
        }
        if ($queue_failed) {
            error_log('[HelpCenter Agent Access] Eligibility was saved, but access reconciliation could not be queued for accounts: '.implode(',',$queue_failed));
            wp_send_json_error(array(
                'message'=>'Eligibility was saved, but existing HelpCenter work could not be queued for cleanup for every removed account. Retry after restoring transactional WordPress options storage.',
                'reconciliation_pending'=>false,
                'accounts_requiring_reconciliation'=>$queue_failed,
            ),503);
        }

        wp_send_json_success(array(
            'message' => 'HelpCenter agent eligibility saved.',
            'selected_additional_users' => count($ids),
            'removed_staff_reconciliation_queued' => count($removed_ids),
        ));
    }

    public static function support_role_admin_notice() {
        if (!current_user_can('create_users') && !current_user_can('edit_users')) return;
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || !in_array($screen->id, array('user-new','user-edit'), true)) return;
        echo '<div class="notice notice-info"><p><strong>HelpCenter Support Agent:</strong> Select this role in the WordPress Role dropdown to add this user to Support Agents and make them available for selection in Human Support settings.</p></div>';
    }

    public static function ensure_role() {
        $role = get_role('hc_support_agent');
        if (!$role) {
            add_role('hc_support_agent','HelpCenter Support Agent',array('read'=>true,'hc_agent_portal_access'=>true,'hc_manage_ai_escalations'=>true));
            $role = get_role('hc_support_agent');
        }
        if ($role) {
            $role->add_cap('read');
            $role->add_cap('hc_agent_portal_access');
            $role->add_cap('hc_manage_ai_escalations');
            $role->add_cap('hck_reply_tickets');
            // Support agents may work assigned HCK tickets only; never grant global ticket browsing.
            $role->remove_cap('hck_view_tickets');
        }
        // Managers use the same restricted, assigned-ticket portal; this is not a WordPress admin role.
        $manager = get_role('hc_support_manager');
        if (!$manager) $manager = add_role('hc_support_manager', 'HelpCenter Support Manager', array('read'=>true,'hc_agent_portal_access'=>true,'hc_manage_ai_escalations'=>true,'hc_manage_support_team'=>true,'hck_reply_tickets'=>true));
        $manager = get_role('hc_support_manager');
        if ($manager) {
            foreach (array('read','hc_agent_portal_access','hc_manage_ai_escalations','hc_manage_support_team','hck_reply_tickets') as $cap) $manager->add_cap($cap);
            $manager->remove_cap('hck_view_tickets');
        }
    }
    /**
     * Whether this account may use the HelpCenter Agent Desk on this site.
     * Explicitly configured staff are limited to the same WordPress roles
     * accepted by the Support Operation access selector.
     */
    public static function user_has_helpcenter_access($user_id,$include_admin_override=false) {
        $user_id=absint($user_id);
        $user=$user_id?get_userdata($user_id):false;
        if (!$user) return false;

        if (in_array('hc_support_agent',(array)$user->roles,true)
            || in_array('hc_support_manager',(array)$user->roles,true)
            || user_can($user,'hc_agent_portal_access')
            || user_can($user,'hc_manage_ai_escalations')) return true;

        if ($include_admin_override && user_can($user,'manage_options')) return true;

        if (!class_exists('HC_Core')) return false;
        $configured=preg_split('/[,;\\s]+/',(string)HC_Core::get_setting('hc_ai_support_agent_ids',''));
        $configured_ids=array_values(array_unique(array_filter(array_map('absint',(array)$configured))));
        if (!in_array($user_id,$configured_ids,true)) return false;

        $allowed_roles=array('administrator','editor','author','shop_manager');
        return (bool)array_intersect($allowed_roles,(array)$user->roles);
    }

    /**
     * Read the durable forced-logout marker for non-portal endpoints such as
     * signed attachment delivery. A database error is treated as blocked.
     */
    public static function agent_is_forced_logged_out($user_id) {
        $user_id=absint($user_id);
        if (!$user_id) return true;
        global $wpdb;
        $presence_table=$wpdb->prefix.'hc_ai_support_presence';
        $wpdb->last_error='';
        $forced=$wpdb->get_var($wpdb->prepare(
            "SELECT force_logged_out FROM {$presence_table} WHERE user_id=%d",
            $user_id
        ));
        if ($forced===null && !empty($wpdb->last_error)) {
            error_log('[Support Attachment Access] Could not verify forced-logout state for agent '.$user_id.'.');
            return true;
        }
        return (int)$forced===1;
    }

    private static function agent() {
        return self::user_has_helpcenter_access(get_current_user_id(),false);
    }
    private static function supervisor() { return current_user_can('manage_options') || current_user_can('hc_manage_support_team'); }
    private static function workspace_note_supervisor() {
        $user = wp_get_current_user();
        // Support managers are supervisors in the Agent Desk. Do not infer
        // supervisor access from hc_manage_ai_escalations alone: regular agents
        // also hold that capability for live-chat conversion.
        return self::supervisor()
            || ($user && $user->exists() && in_array('hc_support_manager', (array) $user->roles, true))
            || (function_exists('hck_is_supervisor_user') && hck_is_supervisor_user());
    }

    /** The directory, ticket picker and transfer endpoint share one eligible-staff set. */
    private static function eligible_support_agent_ids() {
        $configured_ids=array_values(array_unique(array_filter(array_map(
            'absint',
            preg_split('/[,;\\s]+/',(string)HC_Core::get_setting('hc_ai_support_agent_ids',''))
        ))));
        $role_ids=get_users(array('role__in'=>array('hc_support_agent','hc_support_manager'),'fields'=>'ID','number'=>500));
        $portal_ids=get_users(array('capability'=>'hc_agent_portal_access','fields'=>'ID','number'=>500));
        $manage_ids=get_users(array('capability'=>'hc_manage_ai_escalations','fields'=>'ID','number'=>500));
        $ids=array_values(array_unique(array_filter(array_map('absint',array_merge(
            $configured_ids,(array)$role_ids,(array)$portal_ids,(array)$manage_ids
        )))));
        return array_values(array_filter($ids,function($id) {
            return self::user_has_helpcenter_access((int)$id,false);
        }));
    }

    /**
     * Older create_agent() versions copied every dedicated agent into the
     * additional-staff allow-list. Remove those redundant entries once: role
     * membership remains the grant while the role exists, but a later role
     * change can now revoke access instead of being masked by that old entry.
     */
    public static function normalize_agent_allowlist_role_grants() {
        if (get_option('hc_agent_allowlist_role_grants_migrated_135') === '1') return;
        global $wpdb;
        $table=$wpdb->prefix.'hc_settings';
        $wpdb->last_error='';
        $found=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)));
        if (!empty($wpdb->last_error) || $found!==$table) {
            error_log('[HelpCenter Agent Access] Could not verify settings storage for the role-grant allow-list migration.');
            return;
        }

        $wpdb->last_error='';
        $raw=$wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM {$table} WHERE setting_key=%s",
            'hc_ai_support_agent_ids'
        ));
        if (!empty($wpdb->last_error)) {
            error_log('[HelpCenter Agent Access] Could not read the staff allow-list for role-grant normalization: '.$wpdb->last_error);
            return;
        }
        if ($raw===null || trim((string)$raw)==='') {
            update_option('hc_agent_allowlist_role_grants_migrated_135','1',false);
            return;
        }

        $ids=array_values(array_unique(array_filter(array_map(
            'absint',preg_split('/[,;\\s]+/',(string)$raw)
        ))));
        $keep=array();
        foreach ($ids as $id) {
            $user=get_userdata($id);
            if ($user && array_intersect(
                array('hc_support_agent','hc_support_manager'),
                (array)$user->roles
            )) continue;
            $keep[]=$id;
        }
        $clean=implode(',',$keep);
        if ($clean!==(string)$raw) {
            $saved=$wpdb->update(
                $table,
                array('setting_value'=>$clean),
                array('setting_key'=>'hc_ai_support_agent_ids'),
                array('%s'),
                array('%s')
            );
            if ($saved===false) {
                error_log('[HelpCenter Agent Access] Could not remove redundant role-granted entries from the staff allow-list: '.$wpdb->last_error);
                return;
            }
            $wpdb->last_error='';
            $verified=$wpdb->get_var($wpdb->prepare(
                "SELECT setting_value FROM {$table} WHERE setting_key=%s",
                'hc_ai_support_agent_ids'
            ));
            if (!empty($wpdb->last_error) || (string)$verified!==$clean) {
                error_log('[HelpCenter Agent Access] Role-grant allow-list migration could not be verified after saving.');
                return;
            }
        }
        update_option('hc_agent_allowlist_role_grants_migrated_135','1',false);
    }

    /** Issue fresh agent/HCK nonces when a cached page outlives its AJAX security token. */
    public static function refresh_nonce() {
        if (!is_user_logged_in() || (!self::agent() && !self::supervisor())) {
            wp_send_json_error(array('message'=>'Your agent session has expired. Sign in again to continue.'), 403);
        }
        wp_send_json_success(array(
            'nonce' => wp_create_nonce('hc_agent_portal'),
            'hck_nonce' => wp_create_nonce('hck_nonce'),
        ));
    }

    private static function guard() {
        if (!self::agent() && !self::supervisor()) {
            wp_send_json_error(array('message'=>'Agent portal access required.'),403);
        }
        if (!wp_verify_nonce($_POST['nonce']??'','hc_agent_portal')) {
            wp_send_json_error(array('message'=>'Session expired. Refresh and sign in again.'),403);
        }

        // Invalidating WordPress session cookies is not enough for a request
        // already in flight. The durable force-logout marker also denies any
        // subsequent Agent Desk AJAX call until the agent authenticates again.
        if (self::agent()) {
            global $wpdb;
            $presence_table=$wpdb->prefix.'hc_ai_support_presence';
            $wpdb->last_error='';
            $forced=$wpdb->get_var($wpdb->prepare(
                "SELECT force_logged_out FROM {$presence_table} WHERE user_id=%d",
                get_current_user_id()
            ));
            if ($forced===null && !empty($wpdb->last_error)) {
                wp_send_json_error(array('message'=>'Agent session status could not be verified. Please sign in again.'),503);
            }
            if ((int)$forced===1) {
                wp_send_json_error(array('message'=>'Your support access was ended by a supervisor. Sign in again to restore access.'),403);
            }
        }
    }
    public static function restrict_agent_admin() {
        if (!is_admin() || wp_doing_ajax() || !self::agent()) {
            return;
        }

        $user = wp_get_current_user();

        // Keep the WordPress backend available to site administrators.
        if (in_array('administrator', (array) $user->roles, true)
            || current_user_can('manage_options')) {
            return;
        }

        wp_safe_redirect(home_url('/support-agent/'));
        exit;
    }
    public static function hide_admin_bar($show) { return self::agent() ? false : $show; }
    /**
     * Return the request path relative to the WordPress home path. This also
     * works when WordPress is installed in a subdirectory.
     */
    private static function support_agent_request_path($url = '') {
        if ($url === '') $url = wp_unslash($_SERVER['REQUEST_URI'] ?? '');
        $path = (string) wp_parse_url((string) $url, PHP_URL_PATH);
        $home_path = (string) wp_parse_url(home_url('/'), PHP_URL_PATH);
        $home_path = untrailingslashit($home_path);
        if ($home_path !== '' && $home_path !== '/' && strpos($path, $home_path . '/') === 0) {
            $path = substr($path, strlen($home_path));
        }
        return '/' . trim($path, '/') . '/';
    }

    public static function disable_support_agent_canonical_redirect($redirect_url, $requested_url) {
        $path = self::support_agent_request_path($requested_url);
        return preg_match('#^/support-agent(?:/|$)#', $path) ? false : $redirect_url;
    }

    public static function disable_cache() {
        $page = get_query_var('hc_page');
        $path = self::support_agent_request_path();
        $is_agent_page = in_array($page, array('agent-portal','agent-login','agent-forgot','agent-reset'), true)
            || (bool) preg_match('#^/support-agent(?:/(?:ticket/\\d+|queue/(?:assigned|closed|created)|search|profile|login|forgot-password|reset-password))?/$#', $path);
        if (!$is_agent_page) return;
        if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
        if (!defined('DONOTCACHEOBJECT')) define('DONOTCACHEOBJECT', true);
        if (!defined('DONOTCACHEDB')) define('DONOTCACHEDB', true);
        nocache_headers();
        if (!headers_sent()) header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
    }

    public static function route() {
        $page = get_query_var('hc_page');
        if (!$page) {
            $path = self::support_agent_request_path();
            if ($path === '/support-agent/' || preg_match('#^/support-agent/(?:ticket/\\d+|queue/(?:assigned|closed|created)|search|profile)/$#', $path)) {
                $page = 'agent-portal';
                if (preg_match('#^/support-agent/ticket/(\\d+)/$#', $path, $match)) {
                    set_query_var('hc_agent_ticket', absint($match[1]));
                } elseif (preg_match('#^/support-agent/queue/(assigned|closed|created)/$#', $path, $match)) {
                    set_query_var('hc_agent_tab', sanitize_key($match[1]));
                } elseif ($path === '/support-agent/search/') {
                    set_query_var('hc_agent_view', 'search');
                } elseif ($path === '/support-agent/profile/') {
                    set_query_var('hc_agent_view', 'profile');
                }
            } elseif ($path === '/support-agent/login/') {
                $page = 'agent-login';
            } elseif ($path === '/support-agent/forgot-password/') {
                $page = 'agent-forgot';
            } elseif ($path === '/support-agent/reset-password/') {
                $page = 'agent-reset';
            }
            if ($page) set_query_var('hc_page', $page);
        }
        if ($page === 'agent-login') { self::login_page(); exit; }
        if ($page === 'agent-forgot') { self::forgot_password_page(); exit; }
        if ($page === 'agent-reset') { self::reset_password_page(); exit; }
        if ($page === 'agent-portal') {
            if (!self::agent()) { wp_safe_redirect(home_url('/support-agent/login/')); exit; }
            self::portal_page();
            exit;
        }
    }

    public static function agent_login_offline($login,$user) {
        if(!$user || !self::user_has_helpcenter_access((int)$user->ID,false)) return;
        $user_id=(int)$user->ID;
        $saved=self::set_availability_session($user_id,'offline','login',false);
        if($saved===false) {
            // Fail closed if the transactional transition is unavailable:
            // clear the presence bit and close open intervals, but preserve an
            // existing forced-logout marker until a verified login transition.
            global $wpdb;
            $presence=$wpdb->prefix.'hc_ai_support_presence';
            $sessions=$wpdb->prefix.'support_agent_availability_sessions';
            $now=current_time('mysql');
            $presence_saved=$wpdb->query($wpdb->prepare(
                "INSERT INTO {$presence} (user_id,is_available,last_seen,force_logged_out) VALUES (%d,0,%s,0) ON DUPLICATE KEY UPDATE is_available=0,last_seen=VALUES(last_seen)",
                $user_id,$now
            ));
            self::ensure_availability_session_table();
            $sessions_closed=$wpdb->query($wpdb->prepare(
                "UPDATE {$sessions} SET ended_at=%s WHERE user_id=%d AND ended_at IS NULL",
                $now,$user_id
            ));
            if($presence_saved===false || $sessions_closed===false) {
                error_log('[Support Availability] Login could not fully reconcile offline state for agent '.$user_id.': '.$wpdb->last_error);
            }
        }
        if(class_exists('HC_Realtime')) HC_Realtime::publish_agent_event($user_id,'agent.presence',array('available'=>false));
    }
    public static function agent_logout_offline() {
        $uid=get_current_user_id(); if(!$uid) return; $u=get_userdata($uid);
        if(!$u || !self::user_has_helpcenter_access((int)$u->ID,false)) return;
        global $wpdb;
        if (self::set_availability_session($uid,'offline','logout',false) === false) {
            error_log('[Support Availability] Availability session could not be closed transactionally during agent logout for user '.$uid.'.');
            $presence=$wpdb->prefix.'hc_ai_support_presence';
            $sessions=$wpdb->prefix.'support_agent_availability_sessions';
            $now=current_time('mysql');
            // Preserve an existing forced-logout marker; ordinary logout must
            // not manufacture one. The presence bit is still set Offline.
            $wpdb->query($wpdb->prepare(
                "INSERT INTO {$presence} (user_id,is_available,last_seen,force_logged_out) VALUES (%d,0,%s,0) ON DUPLICATE KEY UPDATE is_available=0,last_seen=VALUES(last_seen)",
                $uid,$now
            ));
            $wpdb->query($wpdb->prepare(
                "UPDATE {$sessions} SET ended_at=%s WHERE user_id=%d AND ended_at IS NULL",
                $now,$uid
            ));
        }
        if(class_exists('HC_Realtime')) HC_Realtime::publish_agent_event($uid,'agent.presence',array('available'=>false));
    }

    public static function ensure_availability_session_table() {
        global $wpdb; $table=$wpdb->prefix.'support_agent_availability_sessions';
        $found=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)));
        if($found===$table) return;
        require_once ABSPATH.'wp-admin/includes/upgrade.php'; $charset=$wpdb->get_charset_collate();
        $sql="CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'offline',
            started_at datetime NOT NULL,
            ended_at datetime NULL,
            source varchar(30) NOT NULL DEFAULT 'helpcenter',
            PRIMARY KEY  (id),
            KEY user_status (user_id,status),
            KEY user_started (user_id,started_at),
            KEY ended_at (ended_at)
        ) {$charset};";
        dbDelta($sql);
    }

    /** Fail closed when a transition depends on a transaction but a table is not InnoDB. */
    private static function support_tables_are_transactional($table_names) {
        global $wpdb;
        foreach (array_values(array_unique(array_filter((array)$table_names))) as $table_name) {
            $wpdb->last_error='';
            $table_status=$wpdb->get_row($wpdb->prepare(
                'SHOW TABLE STATUS WHERE Name = %s',
                (string)$table_name
            ));
            if (!$table_status || !empty($wpdb->last_error) || strtolower((string)($table_status->Engine??''))!=='innodb') {
                error_log('[Support Availability] Transactional table is missing or not InnoDB: '.(string)$table_name);
                return false;
            }
        }
        return true;
    }

    private static function set_availability_session($user_id,$status,$source='helpcenter',$force_logged_out=false) {
        global $wpdb; $table=$wpdb->prefix.'support_agent_availability_sessions';
        $user_id=absint($user_id);
        if (!$user_id || !in_array($status,array('available','offline'),true)) return false;

        self::ensure_availability_session_table();
        $now=current_time('mysql');
        $presence_table=$wpdb->prefix.'hc_ai_support_presence';
        if (!self::support_tables_are_transactional(array($wpdb->users,$presence_table,$table))) {
            error_log('[Support Availability] Refusing a session transition because its lock/session tables cannot guarantee rollback.');
            return false;
        }

        // Start before reading session state. Locking the stable WordPress user
        // row also serializes transitions when there is no active session row
        // yet (a session-row lock alone cannot protect that empty state).
        if ($wpdb->query('START TRANSACTION')===false) {
            error_log('[Support Availability] Could not start session transition transaction.');
            return false;
        }
        $locked_user=$wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->users} WHERE ID=%d FOR UPDATE",$user_id));
        if ((int)$locked_user!==$user_id || !empty($wpdb->last_error)) {
            $wpdb->query('ROLLBACK');
            error_log('[Support Availability] Could not lock the agent user row for a session transition.');
            return false;
        }

        // A stale browser request that started before a supervisor's force
        // logout must not clear the forced marker after waiting on the user lock.
        $wpdb->last_error='';
        $existing_forced=$wpdb->get_var($wpdb->prepare(
            "SELECT force_logged_out FROM {$presence_table} WHERE user_id=%d FOR UPDATE",
            $user_id
        ));
        if (!empty($wpdb->last_error)) {
            $wpdb->query('ROLLBACK');
            error_log('[Support Availability] Could not verify existing force-logout state.');
            return false;
        }
        if ((int)$existing_forced===1 && !$force_logged_out && $status==='available' && $source!=='admin') {
            $wpdb->query('ROLLBACK');
            error_log('[Support Availability] Ignored an availability request from an invalidated agent session.');
            return false;
        }

        // Lock every open row, not just the newest one. This repairs any
        // duplicates left by older concurrent requests while ensuring only
        // one current availability interval remains after this transaction.
        $active_rows=$wpdb->get_results($wpdb->prepare(
            "SELECT id,status FROM {$table} WHERE user_id=%d AND ended_at IS NULL ORDER BY id DESC FOR UPDATE",
            $user_id
        ));
        if (!is_array($active_rows)) {
            $wpdb->query('ROLLBACK');
            error_log('[Support Availability] Could not read active availability sessions.');
            return false;
        }

        // Keep the canonical presence flag and its time-accounting interval
        // in the same transaction. Admin actions and logout must not leave an
        // open "available" interval behind after setting the agent offline.
        $login_reset = ($source==='login' && $status==='offline');
        if ((int)$existing_forced===1 && !$force_logged_out && !$login_reset && !($source==='admin' && $status==='available')) {
            // Preserve forced-out state for stale portal requests and ordinary
            // offline transitions. A fresh authenticated login may clear the
            // marker, but its requested state is deliberately Offline.
            $force_logged_out=1;
        } else {
            $force_logged_out = $force_logged_out ? 1 : 0;
        }
        if ($force_logged_out && $status !== 'offline') {
            $wpdb->query('ROLLBACK');
            error_log('[Support Availability] A forced-logout transition must be offline.');
            return false;
        }
        $presence_saved = $wpdb->query($wpdb->prepare(
            "INSERT INTO {$presence_table} (user_id,is_available,last_seen,force_logged_out) VALUES (%d,%d,%s,%d) ON DUPLICATE KEY UPDATE is_available=VALUES(is_available),last_seen=VALUES(last_seen),force_logged_out=VALUES(force_logged_out)",
            $user_id, ($status === 'available' ? 1 : 0), $now, $force_logged_out
        ));
        if ($presence_saved === false) {
            $wpdb->query('ROLLBACK');
            error_log('[Support Availability] Could not save the agent presence state.');
            return false;
        }

        // Older releases could leave more than one open interval for an agent.
        // Keep the oldest one as the canonical continuous session and collapse
        // duplicate intervals to zero length so historical totals are not double-counted.
        if (count($active_rows)>1) {
            $canonical=$active_rows[count($active_rows)-1];
            $repaired=$wpdb->query($wpdb->prepare(
                "UPDATE {$table} SET ended_at=started_at WHERE user_id=%d AND ended_at IS NULL AND id<>%d",
                $user_id,(int)$canonical->id
            ));
            if ($repaired===false) {
                $wpdb->query('ROLLBACK');
                error_log('[Support Availability] Could not reconcile duplicate open availability sessions.');
                return false;
            }
            $active_rows=array($canonical);
        }

        if (count($active_rows)===1 && (string)$active_rows[0]->status===$status && !($source==='login' && $status==='offline')) {
            if ($wpdb->query('COMMIT')===false) {
                $wpdb->query('ROLLBACK');
                error_log('[Support Availability] Could not commit an unchanged availability session.');
                return false;
            }
            return true;
        }

        if ($active_rows) {
            $closed=$wpdb->query($wpdb->prepare(
                "UPDATE {$table} SET ended_at=%s WHERE user_id=%d AND ended_at IS NULL",
                $now,$user_id
            ));
            if ($closed===false) {
                $wpdb->query('ROLLBACK');
                error_log('[Support Availability] Could not close previous availability sessions.');
                return false;
            }
        }

        if ($status!=='offline') {
            $inserted=$wpdb->insert($table,array(
                'user_id'=>$user_id,
                'status'=>$status,
                'started_at'=>$now,
                'ended_at'=>null,
                'source'=>sanitize_key($source)
            ),array('%d','%s','%s','%s','%s'));
            if ($inserted===false) {
                $wpdb->query('ROLLBACK');
                error_log('[Support Availability] Could not create the new availability session.');
                return false;
            }
        }

        if ($wpdb->query('COMMIT')===false) {
            $wpdb->query('ROLLBACK');
            error_log('[Support Availability] Could not commit the availability session transition.');
            return false;
        }
        return true;
    }

    /**
     * Presence rows are stored with current_time('mysql'), which is a
     * WordPress site-local datetime (not UTC). Parse them in the configured
     * WordPress timezone before comparing their real Unix age with time().
     * A small future tolerance protects against minor clock skew while
     * preventing a future-dated row from keeping an agent online indefinitely.
     */
    private static function is_presence_fresh($last_seen, $max_age = 35) {
        $last_seen = trim((string) $last_seen);
        if ($last_seen === '' || !function_exists('wp_timezone')) return false;

        $seen = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $last_seen, wp_timezone());
        $errors = DateTimeImmutable::getLastErrors();
        if (!$seen || (is_array($errors) && ($errors['warning_count'] || $errors['error_count']))) return false;

        $now = time();
        $age = max(1, absint($max_age));
        $seen_at = $seen->getTimestamp();
        return $seen_at >= ($now - $age) && $seen_at <= ($now + 5);
    }

    /**
     * SLA deadlines in ticket tables are WordPress-local DATETIME values.
     * Parse them with the site's configured timezone before comparing them
     * with real Unix timestamps. Never append UTC to a local database value or
     * compare it with current_time('timestamp'), which is offset-adjusted.
     */
    private static function site_datetime_timestamp($value) {
        $value = trim((string) $value);
        if ($value === '' || !function_exists('wp_timezone')) return null;

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, wp_timezone());
        $errors = DateTimeImmutable::getLastErrors();
        if (!$parsed || (is_array($errors) && ($errors['warning_count'] || $errors['error_count']))) return null;

        return $parsed->getTimestamp();
    }

    private static function availability_totals($user_id) {
        global $wpdb; $table=$wpdb->prefix.'support_agent_availability_sessions'; $today=current_time('Y-m-d'); $now=current_time('mysql');
        $seconds=(int)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(GREATEST(0,TIMESTAMPDIFF(SECOND,GREATEST(started_at,%s),LEAST(COALESCE(ended_at,%s),%s)))),0) FROM {$table} WHERE user_id=%d AND status='available' AND started_at<%s AND (ended_at IS NULL OR ended_at>%s)",$today.' 00:00:00',$now,$now,$user_id,$now,$today.' 00:00:00'));
        $active=$wpdb->get_row($wpdb->prepare("SELECT started_at FROM {$table} WHERE user_id=%d AND status='available' AND ended_at IS NULL ORDER BY id DESC LIMIT 1",$user_id));
        return array('available_seconds_today'=>max(0,$seconds),'available_since'=>$active?$active->started_at:null);
    }
    private static function auth_card($title,$subtitle,$body) { status_header(200);nocache_headers();?><!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?php echo esc_html($title); ?></title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap"><style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:radial-gradient(circle at 15% 10%,#e9e7ff,transparent 35%),linear-gradient(135deg,#f6f7fb,#edf1f8);font:15px Inter,system-ui;color:#20283b}.auth{width:min(440px,100%);padding:34px;background:#fff;border:1px solid #e6e9f1;border-radius:22px;box-shadow:0 24px 80px #24304a18}.brand{display:flex;align-items:center;gap:11px;margin-bottom:26px;font-weight:750}.mark{width:42px;height:42px;display:grid;place-items:center;border-radius:14px;background:#eeedff;color:#5146bd;font-size:21px}.eyebrow{color:#746bc9;font-size:10px;font-weight:800;letter-spacing:1.5px}h1{font-size:25px;letter-spacing:-.6px;margin:7px 0}.muted{color:#748096;line-height:1.6;margin:0 0 22px}label{display:block;font-weight:650;font-size:12px;margin:15px 0 7px}input{width:100%;height:47px;border:1px solid #dfe4ee;border-radius:11px;padding:0 13px;font:inherit;outline:none}input:focus{border-color:#8e85df;box-shadow:0 0 0 3px #786ce51b}button{width:100%;height:47px;margin-top:20px;border:0;border-radius:11px;background:#5146b8;color:#fff;font-weight:700;font-size:14px;cursor:pointer}button:hover{background:#40369e}.notice{padding:12px 14px;border-radius:10px;background:#f2f0ff;color:#4b438e;line-height:1.5;margin:16px 0}.error{background:#fff0f0;color:#a92f38}.links{display:flex;justify-content:space-between;gap:12px;margin-top:20px;font-size:12px}.links a{color:#5146b8;text-decoration:none;font-weight:650}
 



/* v124: conversation-first layout refinement and unmistakable original concern */
.layout{grid-template-columns:minmax(270px,300px) minmax(0,1fr) 0!important;position:relative!important;gap:0!important;background:#f4f6fb!important}
.details{position:fixed!important;z-index:80!important;top:72px!important;right:0!important;bottom:0!important;width:min(390px,92vw)!important;max-width:100%!important;transform:translateX(105%)!important;visibility:hidden!important;transition:transform .24s ease,visibility .24s ease!important;box-shadow:-18px 0 55px rgba(20,32,58,.16)!important;border-left:1px solid #e4e9f2!important}
.layout.details-open .details{transform:translateX(0)!important;visibility:visible!important}
.details-scrim{position:fixed!important;z-index:79!important;inset:72px 0 0!important;background:rgba(20,28,45,.28)!important;backdrop-filter:blur(2px)!important}
.layout.details-open+.details-scrim{display:block!important}
.main{background:#f4f6fb!important;min-width:0!important}
.chathead{position:relative!important;z-index:3!important;min-height:76px!important;padding:12px clamp(14px,2.4vw,30px)!important;background:#fff!important;border-bottom:1px solid #e8edf4!important;box-shadow:0 3px 14px rgba(22,34,58,.035)!important}
.chatbody{padding:24px clamp(14px,4vw,64px)!important;gap:18px!important;background:#f4f6fb!important}
.msg{max-width:min(820px,90%)!important;gap:9px!important;align-items:flex-end!important}
.msg-content{padding:14px 17px!important;border-radius:16px!important;border:1px solid #e6ebf2!important;box-shadow:0 4px 14px rgba(27,43,71,.045)!important;font-size:13px!important;line-height:1.7!important}
.msg.visitor .msg-content{background:#fff!important;border-top-left-radius:5px!important}
.msg.agent .msg-content{background:#eaf1ff!important;border-color:#dce7fb!important;border-top-right-radius:5px!important;color:#25395c!important}
.msg.ai .msg-content{background:#f1efff!important;border-color:#e4e0fb!important}
.msg.initial-concern .msg-content{border:1px solid #b9c9ec!important;box-shadow:0 0 0 3px rgba(91,126,190,.09),0 6px 18px rgba(27,43,71,.06)!important;background:linear-gradient(145deg,#fff,#f7faff)!important}
.initial-concern-label{display:inline-flex;align-items:center;padding:3px 7px;border-radius:6px;background:#e8efff;color:#345a9d;font-size:9px;font-weight:850;letter-spacing:.07em}
.compose{position:relative!important;z-index:4!important;background:#fff!important;border-top:1px solid #e6ebf2!important;box-shadow:0 -6px 20px rgba(25,39,65,.045)!important;padding:12px clamp(12px,2vw,26px) max(14px,env(safe-area-inset-bottom))!important}
.compose textarea{min-height:76px!important;max-height:150px!important;background:#f8faff!important;border:1px solid #e1e8f2!important;border-radius:13px!important}
.compose .actions{display:flex!important;justify-content:flex-end!important;gap:9px!important}
.compose .actions #send{min-width:150px!important;min-height:43px!important}
.side{border-right:1px solid #e7ecf3!important;background:#fff!important}
.ticket{border:1px solid transparent!important;border-radius:13px!important;margin:4px 2px!important}
.ticket.sel{background:#eef3ff!important;border-color:#dce6fa!important;box-shadow:inset 3px 0 #5278c7!important}
.detail-card{border-radius:13px!important;border-color:#e7ecf3!important;box-shadow:0 3px 12px rgba(22,34,58,.035)!important}
@media(max-width:1050px){.layout{grid-template-columns:280px minmax(0,1fr) 0!important}.details{top:65px!important}.details-scrim{inset:65px 0 0!important}}
@media(max-width:760px){.layout{display:block!important;position:relative!important;height:calc(100dvh - 64px)!important}.side{position:absolute!important;inset:0!important;width:100%!important;z-index:5!important;transform:translateX(0)!important;transition:transform .22s ease!important}.layout.open .side{transform:translateX(-102%)!important}.main{position:absolute!important;inset:0!important;width:100%!important}.chathead{min-height:64px!important;padding:8px 10px!important;gap:6px!important}.chathead>div:first-child{min-width:0!important}.chathead strong{font-size:13px!important}.chatbody{padding:14px 10px!important;gap:13px!important}.msg{max-width:96%!important}.msg-content{padding:11px 12px!important;font-size:12px!important}.compose{max-height:43dvh!important;padding:8px 9px calc(8px + env(safe-area-inset-bottom))!important}.compose textarea{min-height:58px!important;max-height:100px!important;font-size:16px!important}.compose .assist{display:flex!important;overflow-x:auto!important;flex-wrap:nowrap!important;gap:6px!important}.compose .assist .btn{flex:0 0 auto!important}.compose .actions{position:static!important;padding-top:7px!important}.compose .actions #send{width:100%!important}.details{top:0!important;bottom:0!important;width:min(92vw,390px)!important}.details-scrim{inset:0!important}.layout.details-open .details{transform:translateX(0)!important}}

/* v136: repair upload cleanup and make queue transitions visibly asynchronous */
.hc-queue-loading{min-height:86px;display:flex;align-items:center;justify-content:center;gap:10px;color:#64748b;font-size:12px;padding:20px}.hc-queue-loading i{color:#6255ed;font-size:16px}.tab[disabled]{opacity:.65;cursor:wait}.home-ticket-list[aria-busy="true"],.list[aria-busy="true"]{cursor:progress}.hc-composer-loading{opacity:.72}.hc-composer-loading textarea{cursor:wait}
/* v140: compact icon-only composer tools with hover/focus tooltips */
.assist{display:flex;align-items:center;gap:7px;flex-wrap:wrap;margin:7px 0}
.assist .hc-tool-icon{position:relative;display:inline-grid;place-items:center;width:36px;min-width:36px;height:34px;min-height:34px;padding:0;border:1px solid #e1e6ef;border-radius:8px;background:#fff;color:#64748b;font-size:14px;cursor:pointer}
.assist .hc-tool-icon:hover,.assist .hc-tool-icon:focus-visible{color:#5146c8;border-color:#c9c6fa;background:#f7f6ff;outline:none}
.assist .hc-tool-icon:after{content:attr(data-tooltip);position:absolute;left:50%;bottom:calc(100% + 9px);z-index:90;transform:translate(-50%,4px);padding:7px 9px;border-radius:6px;background:#20283a;color:#fff;font-size:10px;font-weight:650;line-height:1.2;white-space:nowrap;box-shadow:0 5px 16px #17243a2b;opacity:0;visibility:hidden;pointer-events:none;transition:opacity .14s ease,transform .14s ease,visibility .14s}
.assist .hc-tool-icon:hover:after,.assist .hc-tool-icon:focus-visible:after{opacity:1;visibility:visible;transform:translate(-50%,0)}
.hc-live-info-card{display:none;margin:12px 0 4px;padding:11px 12px;border:1px solid #dce7f4;border-left:3px solid #4385bd;border-radius:9px;background:linear-gradient(135deg,#f5f9ff,#fbfdff);color:#33465c;font-size:10px;line-height:1.55}
.hc-live-info-card.is-visible{display:block;animation:hcInfoIn .2s ease-out}
.hc-live-info-card .hc-live-info-title{display:flex;align-items:center;gap:7px;margin:0 0 5px;font-size:11px;font-weight:800;color:#264e76}
.hc-live-info-card .hc-live-info-title i{color:#4385bd}
.hc-live-info-card p{margin:0;color:#6c7d91}
@keyframes hcInfoIn{from{opacity:0;transform:translateY(4px)}to{opacity:1;transform:translateY(0)}}
@media(max-width:760px){.assist .hc-tool-icon{width:34px;min-width:34px;height:34px}}

.assist{display:flex;align-items:center;gap:7px;flex-wrap:nowrap}.assist .btn{width:36px;min-width:36px;height:34px;min-height:34px;padding:0!important;display:inline-flex;align-items:center;justify-content:center;overflow:hidden;font-size:0!important;white-space:nowrap;position:relative}.assist .btn i{font-size:14px!important;line-height:1}.assist .btn:hover,.assist .btn:focus-visible{width:auto;min-width:36px;padding:0 10px!important;gap:7px;font-size:10px!important;z-index:4}.assist .btn:hover i,.assist .btn:focus-visible i{font-size:13px!important}.assist .btn:focus-visible{outline:2px solid #7770ef;outline-offset:2px}

/* v137: calm loading state and clear handoff receipt. */
.hc-chat-loading{align-self:center!important;width:min(390px,calc(100% - 28px))!important;min-height:188px!important;margin:auto!important;padding:25px 24px!important;display:flex!important;flex-direction:column!important;align-items:center!important;justify-content:center!important;gap:10px!important;text-align:center!important;background:#fff!important;border:1px solid #e2e8f2!important;border-radius:16px!important;box-shadow:0 12px 34px rgba(28,43,72,.08)!important;color:#2b3b53!important}
.hc-chat-loading .hc-chat-spinner{width:34px!important;height:34px!important;display:block!important;border:3px solid #e8eaff!important;border-top-color:#554de8!important;border-right-color:#8b87f5!important;border-radius:50%!important;animation:hcChatSpin .8s linear infinite!important}
.hc-chat-loading strong{font-size:13px!important;font-weight:800!important;letter-spacing:.01em!important}
.hc-chat-loading small{max-width:290px!important;color:#7a879b!important;font-size:11px!important;line-height:1.55!important}
@keyframes hcChatSpin{to{transform:rotate(360deg)}}
.hc-handoff-banner[hidden]{display:none!important}
.hc-handoff-banner{position:relative;z-index:3;display:flex;align-items:center;gap:13px;margin:12px 16px 0;padding:13px 16px;border:1px solid #cfe8dc;border-radius:13px;background:linear-gradient(110deg,#f1fbf6 0%,#f7fbff 100%);box-shadow:0 5px 16px rgba(24,67,52,.045);color:#24483d}
.hc-handoff-mark{width:38px;height:38px;flex:0 0 38px;display:grid;place-items:center;border-radius:11px;background:#d8f2e5;color:#16845c;font-size:17px}
.hc-handoff-copy{min-width:0;flex:1}
.hc-handoff-copy .eyebrow{display:block;margin:0 0 3px;color:#16845c;font-size:9px;font-weight:850;letter-spacing:.08em}
.hc-handoff-copy strong{display:block;color:#203c35;font-size:12px;font-weight:850}
.hc-handoff-copy p{margin:3px 0 0;color:#5c756b;font-size:10px;line-height:1.5}
.hc-handoff-meta{display:flex;flex-direction:column;align-items:flex-end;gap:4px;flex:0 0 auto;color:#58776b;font-size:9px;text-align:right}
.hc-handoff-meta span{display:inline-flex;align-items:center;gap:5px}
.hc-handoff-retry{border:1px solid #b9decd;border-radius:8px;padding:7px 10px;background:#fff;color:#176b4e;font-size:10px;font-weight:750;cursor:pointer}
.layout.ticket-mode .chatbody{min-height:0}
.msg.system{align-self:center!important;max-width:min(720px,92%)!important;justify-content:center!important}
.msg.system .msg-avatar{display:none!important}
.msg.system .msg-content{min-width:0!important;padding:8px 13px!important;border:1px solid #dfe5ef!important;border-radius:999px!important;background:#edf1f7!important;color:#61718a!important;box-shadow:none!important;text-align:center!important;font-size:10px!important}
.msg.system .who{display:none!important}
.msg.system .msg-text{font-size:10px!important;line-height:1.45!important}
@media(max-width:760px){.hc-handoff-banner{margin:8px 8px 0;padding:10px;gap:9px;align-items:flex-start}.hc-handoff-mark{width:32px;height:32px;flex-basis:32px;font-size:14px}.hc-handoff-meta{display:none}.hc-chat-loading{min-height:154px!important;padding:19px!important}}


/* v138: pinned case brief for every authorized agent; quiet queue/loading states. */
.hc-handoff-brief-panel[hidden]{display:none!important}
.hc-handoff-brief-panel{flex:0 0 auto;margin:10px 14px 0;border:1px solid #d9e2f2;border-radius:13px;background:#f8faff;box-shadow:0 4px 15px rgba(26,43,77,.045);overflow:hidden;color:#273958}
.hc-handoff-brief-panel>summary{display:flex;align-items:center;gap:10px;min-height:42px;padding:10px 13px;list-style:none;cursor:pointer;user-select:none}
.hc-handoff-brief-panel>summary::-webkit-details-marker{display:none}
.hc-handoff-brief-panel>summary>span{display:flex;align-items:center;gap:8px;font-size:11px;font-weight:850;color:#354a70}
.hc-handoff-brief-panel>summary>span i{color:#554de8;font-size:13px}
.hc-handoff-brief-panel>summary>small{margin-left:auto;display:flex;align-items:center;gap:5px;color:#75829a;font-size:9px;font-weight:700}
.hc-handoff-brief-panel>summary>small i{color:#8b94a7}
.hc-handoff-brief-panel .hc-brief-chevron{color:#8b94a7;font-size:10px;transition:transform .18s ease}
.hc-handoff-brief-panel[open] .hc-brief-chevron{transform:rotate(180deg)}
.hc-handoff-brief-body{padding:12px 15px 14px;border-top:1px solid #e5eaf3;color:#40516d;font-size:11px;line-height:1.7;white-space:pre-wrap;overflow-wrap:anywhere;max-height:230px;overflow:auto}
.hc-queue-loading{display:flex;align-items:center;justify-content:center;gap:9px;min-height:74px;padding:16px;color:#74829a;font-size:11px;font-weight:650}
.hc-queue-loading i{color:#5b55e8;font-size:15px}
@media(max-width:760px){.hc-handoff-brief-panel{margin:8px 8px 0}.hc-handoff-brief-panel>summary{padding:9px 10px;gap:7px}.hc-handoff-brief-panel>summary>small{font-size:8px}.hc-handoff-brief-body{max-height:190px;padding:10px 11px;font-size:10px}}


/* v139: polished first-load skeletons, quiet assistant controls and live status card */
.home-ticket-list{grid-template-columns:minmax(0,1fr)!important}
.hc-chat-loading{width:min(520px,calc(100% - 36px))!important;min-height:220px!important;gap:18px!important;padding:28px!important}
.hc-chat-loading .hc-loading-orbit{position:relative;width:48px;height:48px;border:3px solid #e7eaff;border-top-color:#6258ed;border-radius:50%;animation:hcChatSpin .9s linear infinite}
.hc-chat-loading .hc-loading-orbit:after{content:"";position:absolute;width:8px;height:8px;left:17px;top:17px;border-radius:50%;background:#8c86fa;box-shadow:0 0 0 6px #efeeff}
.hc-loading-bubbles{width:min(310px,100%);display:grid;gap:9px}
.hc-loading-bubbles span{height:11px;border-radius:20px;background:linear-gradient(90deg,#edf0f8 20%,#f8f9fd 40%,#edf0f8 60%);background-size:220% 100%;animation:hcSkeletonShimmer 1.25s ease-in-out infinite}
.hc-loading-bubbles span:nth-child(1){width:82%}.hc-loading-bubbles span:nth-child(2){width:100%}.hc-loading-bubbles span:nth-child(3){width:64%;justify-self:end}
@keyframes hcSkeletonShimmer{0%{background-position:100% 0}100%{background-position:-120% 0}}
.hc-chat-loading strong,.hc-chat-loading small{display:none!important}
.assist .btn{font-size:0!important;width:36px!important;min-width:36px!important;height:34px!important;padding:0!important;overflow:visible!important;position:relative!important}
.assist .btn i{font-size:14px!important}
.assist .btn:hover,.assist .btn:focus-visible{width:36px!important;min-width:36px!important;padding:0!important;font-size:0!important}
.assist .btn:after{content:attr(data-tooltip);position:absolute;left:50%;bottom:calc(100% + 9px);transform:translate(-50%,4px);opacity:0;visibility:hidden;white-space:nowrap;padding:7px 9px;border-radius:7px;background:#18253d;color:#fff;font-size:10px;font-weight:650;line-height:1;box-shadow:0 5px 16px #17233b30;pointer-events:none;transition:.15s ease;z-index:30}
.assist .btn:hover:after,.assist .btn:focus-visible:after{opacity:1;visibility:visible;transform:translate(-50%,0)}
.hc-live-info-card{display:flex!important;align-items:flex-start;gap:9px;margin:10px 12px 0!important;padding:11px 13px!important;border:1px solid #dbe6f5!important;border-radius:11px!important;background:linear-gradient(120deg,#f5f8ff,#fff)!important;color:#52637c!important;font-size:10px!important;line-height:1.55!important}
.hc-live-info-card:before{content:"\f05a";font-family:"Font Awesome 6 Free";font-weight:900;color:#655ce8;font-size:14px;flex:0 0 auto;margin-top:1px}
.hc-agent-toast-host{position:fixed;right:20px;top:82px;z-index:999999;display:grid;gap:9px;width:min(360px,calc(100vw - 28px));pointer-events:none}
.hc-agent-toast{display:flex;gap:11px;align-items:flex-start;padding:13px 15px;border:1px solid #d9e2f0;border-radius:12px;background:#fff;color:#24344e;box-shadow:0 12px 36px #17233b22;animation:hcToastIn .22s ease both;pointer-events:auto}
.hc-agent-toast .toast-icon{width:31px;height:31px;flex:0 0 31px;display:grid;place-items:center;border-radius:9px;background:#eeedff;color:#5d55df}
.hc-agent-toast strong{display:block;font-size:11px}.hc-agent-toast small{display:block;margin-top:3px;color:#728099;font-size:10px;line-height:1.45}
.hc-agent-toast button{margin-left:auto;border:0;background:transparent;color:#8793a6;cursor:pointer;font-size:16px}
@keyframes hcToastIn{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:translateY(0)}}
@media(max-width:760px){.hc-agent-toast-host{right:10px;top:65px}}

/* v142: concise case titles, live relative timestamps and subtle first-concern treatment */
/* v145: stable title editor, summary card and hard two-line preview clamp */
.hc-title-edit[hidden]{display:none!important}.hc-summary-generating{position:relative;min-height:116px!important;overflow:hidden!important;border-radius:9px;background:linear-gradient(100deg,#f4f6fb 20%,#fff 38%,#f4f6fb 58%)!important;background-size:220% 100%!important;animation:hc-summary-shimmer 1.35s ease-in-out infinite;color:#64748b!important}.hc-summary-generating:before{content:'';display:block;width:26px;height:26px;margin:5px auto 12px;border:3px solid #dbe3f5;border-top-color:#5968bd;border-radius:50%;animation:hc-title-spin .75s linear infinite}.hc-summary-generating:after{content:'Analysing the customer issue, agent actions and final outcome…';display:block;text-align:center;font-size:10px;font-weight:700;color:#65739a;line-height:1.5}@keyframes hc-summary-shimmer{to{background-position:-220% 0}}#tickets .ticket small.hc-ticket-preview,#tickets .ticket>small.hc-ticket-preview{display:-webkit-box!important;-webkit-box-orient:vertical!important;-webkit-line-clamp:2!important;white-space:normal!important;overflow:hidden!important;text-overflow:ellipsis!important;overflow-wrap:anywhere!important;word-break:break-word!important;line-height:1.4!important;height:2.8em!important;max-height:2.8em!important;min-height:0!important}.hc-title-edit{display:inline-grid;place-items:center;width:25px;height:25px;margin-left:5px;border:1px solid #dfe5f1;border-radius:6px;background:#f7f8fc;color:#6574bd;cursor:pointer;vertical-align:middle}.hc-title-edit:hover{background:#edf1ff;border-color:#c7d0f1}.hc-title-pending{min-height:34px;display:inline-flex;align-items:center;gap:8px}.hc-title-pending:before{content:'';width:9px;height:9px;border:2px solid #cbd3f0;border-top-color:#5968bd;border-radius:50%;animation:hc-title-spin .8s linear infinite;box-shadow:none}@keyframes hc-title-spin{to{transform:rotate(360deg)}}.hc-ticket-preview,.ticket .hc-ticket-preview{display:-webkit-box!important;-webkit-box-orient:vertical!important;-webkit-line-clamp:2!important;white-space:normal!important;overflow:hidden!important;text-overflow:ellipsis!important;overflow-wrap:anywhere!important;word-break:break-word!important;line-height:1.4!important;max-height:2.8em!important}
/* Hard cap: sidebar previews must never expand beyond exactly two text lines. */
#tickets .ticket>small.hc-ticket-preview,#tickets .ticket small.hc-ticket-preview,#tickets small.hc-ticket-preview,.ticket small.hc-ticket-preview,small.hc-ticket-preview{display:-webkit-box!important;-webkit-box-orient:vertical!important;-webkit-line-clamp:2!important;white-space:normal!important;overflow:hidden!important;text-overflow:ellipsis!important;overflow-wrap:anywhere!important;word-break:break-word!important;line-height:1.4em!important;height:2.8em!important;min-height:2.8em!important;max-height:2.8em!important;block-size:2.8em!important;contain:paint!important}
.summary-side{padding:0!important;border:0!important;background:transparent!important}.hc-ai-summary-card{padding:12px;border:1px solid #dce5f2;border-radius:10px;background:linear-gradient(145deg,#f7f9ff,#fff 65%);box-shadow:0 4px 14px rgba(40,62,110,.06)}.hc-ai-summary-card-head{display:flex;align-items:center;gap:8px;margin-bottom:9px;color:#4356a0;font-size:10px;font-weight:850}.hc-ai-summary-card-head i{display:grid;place-items:center;width:25px;height:25px;border-radius:7px;background:#e9edff;color:#5869bd}.hc-ai-summary-content{padding:10px;border:1px solid #e8edf5;border-radius:8px;background:#fff;color:#39485d;font-size:10px;line-height:1.65;overflow-wrap:anywhere}.hc-ai-summary-content h1,.hc-ai-summary-content h2,.hc-ai-summary-content h3{margin:10px 0 5px;color:#2e4375;font-size:11px}.hc-ai-summary-content ul{padding-left:17px;margin:5px 0}.hc-ai-summary-content li{margin:3px 0}.hc-ai-summary-content p{margin:5px 0}.hc-ai-summary-content strong{color:#2e4375}.hc-ai-summary-content pre{white-space:pre-wrap;background:#f4f6fb;padding:8px;border-radius:6px}

.hc-ticket-card-heading{display:flex;flex-direction:column;min-width:0;gap:4px;flex:1}.hc-title-pending{display:inline-flex;align-items:center;gap:7px;min-height:34px;color:#7b8799;font-weight:650}.hc-title-pending:before{content:'';width:7px;height:7px;border-radius:50%;background:#6477c8;box-shadow:0 0 0 4px #edf0fb;animation:hc-title-pulse 1.1s ease-in-out infinite}@keyframes hc-title-pulse{50%{opacity:.35;box-shadow:0 0 0 7px #edf0fb}}.hc-ticket-card-heading>strong,.hc-ticket-list-heading>strong,.hc-history-card-main>strong,.hc-agent-toast small{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;text-overflow:ellipsis;overflow-wrap:anywhere;line-height:1.4}.hc-ticket-card-heading>small,.hc-ticket-list-customer{font-size:9px;color:#8995a5}.hc-ticket-list-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:7px;min-width:0}.hc-ticket-list-heading>strong{min-width:0;flex:1;font-size:10px}.ticket>small{display:block;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.ticket>small.hc-ticket-preview,.ticket .hc-ticket-preview{display:-webkit-box!important;-webkit-box-orient:vertical!important;-webkit-line-clamp:2!important;white-space:normal!important;overflow:hidden!important;text-overflow:ellipsis!important;overflow-wrap:anywhere!important;line-height:1.45!important;max-height:2.9em!important}.msg.initial-concern .msg-content{background:#f4f8fc!important;border-color:#dce8f2!important;box-shadow:inset 2px 0 0 #8eabc5!important}.msg.initial-concern .initial-concern-label{color:#66829e!important;font-size:9px;letter-spacing:.035em}.hc-history-card-main{min-width:0;flex:1}.hc-history-card-main>strong{-webkit-line-clamp:2}.hc-history-card em{flex:0 0 auto}.hc-agent-toast small{max-width:280px;-webkit-line-clamp:2}.home-ticket-card{position:relative;overflow:hidden;border-color:#dfe6f1!important;box-shadow:0 3px 12px rgba(31,48,91,.045)!important;transition:transform .16s,border-color .16s,box-shadow .16s!important}.home-ticket-card:before{content:'';position:absolute;left:0;top:0;bottom:0;width:3px;background:linear-gradient(180deg,#5968c8,#3196a8)}.home-ticket-card header{align-items:flex-start}.home-ticket-card .badge{display:inline-flex;align-items:center;gap:5px;padding:5px 8px;border-radius:6px;background:#eef2ff;color:#4e5db5;font-size:9px;font-weight:750;text-transform:capitalize}.home-ticket-card .badge:before{content:'\f111';font-family:'Font Awesome 6 Free';font-weight:900;font-size:6px}.home-ticket-card footer i{color:#6878c9}.home-ticket-card .hc-card-meta-icon{color:#6b78bd;margin-right:4px}.hc-status-badge{white-space:nowrap;text-transform:capitalize}.hc-status-badge i{font-size:5px}.hc-status-active,.hc-status-waiting_customer{background:#eaf2ff!important;color:#3868a8!important}.hc-status-queued,.hc-status-waiting_agent{background:#fff5e8!important;color:#a66b20!important}.hc-status-closed,.hc-status-converted{background:#eaf7f0!important;color:#2b805b!important}.hc-status-pending_email{background:#f2edff!important;color:#7652aa!important}.history-group-title{display:flex;align-items:center;gap:7px;font-size:10px;font-weight:850;color:#34445c;padding:10px 2px 6px}.history-group-title>i{color:#6170bd}.hc-history-count{margin-left:auto;min-width:20px;padding:3px 6px;border-radius:12px;text-align:center;background:#eef2ff;color:#5665b7;font-size:8px}.home-ticket-card .hc-ticket-card-heading{min-width:0}.home-ticket-card .hc-ticket-card-heading>strong{font-size:12px}.home-ticket-card .hc-ticket-card-heading>small{display:block}.home-ticket-card time{white-space:nowrap;font-variant-numeric:tabular-nums}


/* v149.1: enforce compact sidebar text in the actual ticket-list markup. */
#tickets .ticket{min-width:0!important;max-width:100%!important;overflow:hidden!important;box-sizing:border-box!important;}
#tickets .ticket .hc-ticket-list-heading{display:flex!important;align-items:flex-start!important;gap:6px!important;min-width:0!important;max-width:100%!important;overflow:hidden!important;}
#tickets .ticket .hc-ticket-list-heading>strong{display:-webkit-box!important;-webkit-box-orient:vertical!important;-webkit-line-clamp:2!important;flex:1 1 0!important;min-width:0!important;max-width:100%!important;max-height:2.8em!important;overflow:hidden!important;white-space:normal!important;text-overflow:ellipsis!important;overflow-wrap:anywhere!important;word-break:break-word!important;line-height:1.4em!important;}
#tickets .ticket .hc-ticket-list-heading>.badge{flex:0 0 auto!important;max-width:42%!important;white-space:nowrap!important;}
#tickets .ticket>small.hc-ticket-list-customer{display:block!important;width:100%!important;max-width:100%!important;min-width:0!important;overflow:hidden!important;white-space:nowrap!important;text-overflow:ellipsis!important;}
#tickets .ticket>small.hc-ticket-preview{display:-webkit-box!important;-webkit-box-orient:vertical!important;-webkit-line-clamp:2!important;width:100%!important;max-width:100%!important;min-width:0!important;height:2.72em!important;max-height:2.72em!important;min-height:2.72em!important;overflow:hidden!important;white-space:normal!important;text-overflow:ellipsis!important;overflow-wrap:anywhere!important;word-break:break-word!important;line-height:1.36em!important;box-sizing:border-box!important;}

/* v149 Phase 1: deterministic two-line ticket previews. */
#tickets .ticket{min-width:0!important;width:auto!important;max-width:100%!important;}
#tickets .ticket>small.hc-ticket-preview,#tickets .ticket small.hc-ticket-preview{
 display:-webkit-box!important;-webkit-box-orient:vertical!important;-webkit-line-clamp:2!important;
 width:100%!important;max-width:100%!important;min-width:0!important;height:2.72em!important;min-height:2.72em!important;max-height:2.72em!important;
 margin-top:5px!important;overflow:hidden!important;white-space:normal!important;text-overflow:ellipsis!important;
 overflow-wrap:anywhere!important;word-break:break-word!important;line-height:1.36em!important;box-sizing:border-box!important;
}
#tickets .ticket>small.hc-ticket-preview i{display:inline!important;white-space:nowrap!important;}
.hc-send-status-toast{border-left:3px solid #6274d9!important}
.hc-ai-summary-content{font-size:11px!important;line-height:1.7!important;color:#34445c!important}
.hc-ai-summary-content h1,.hc-ai-summary-content h2,.hc-ai-summary-content h3{margin:12px 0 6px!important;font-weight:850!important;line-height:1.35!important}
.hc-ai-summary-content h1{font-size:15px!important}.hc-ai-summary-content h2{font-size:13px!important}.hc-ai-summary-content h3{font-size:12px!important}
.hc-ai-summary-content p{margin:6px 0!important}.hc-ai-summary-content ul,.hc-ai-summary-content ol{padding-left:19px!important;margin:7px 0!important}.hc-ai-summary-content li{margin:4px 0!important;padding-left:2px!important}
.hc-ai-summary-content blockquote{margin:8px 0!important;padding:7px 10px!important;border-left:3px solid #8292df!important;background:#f5f7ff!important;border-radius:0 7px 7px 0!important}
.hc-ai-summary-content hr{border:0!important;border-top:1px solid #e6ebf4!important;margin:10px 0!important}
.hc-ai-summary-content code{padding:2px 4px!important;border-radius:4px!important;background:#f1f3f8!important;font-family:ui-monospace,monospace!important}
.hc-ai-summary-content pre{overflow:auto!important;white-space:pre-wrap!important;word-break:break-word!important}

/* 2026 agent workspace refinement: grouped WhatsApp-style chat, structured follow-up brief, header alerts and unified search. */
.msg{align-items:flex-start!important;gap:9px!important;margin:7px 0!important;max-width:min(820px,92%)!important}
.msg.agent{align-self:flex-end!important;flex-direction:row-reverse!important}
.msg .msg-avatar{width:30px!important;height:30px!important;flex:0 0 30px!important;border-radius:50%!important;display:grid!important;place-items:center!important;background:#e8edf7!important;color:#465777!important;font-size:11px!important;font-weight:800!important;margin-top:2px!important}
.msg.agent .msg-avatar{background:#e7e5ff!important;color:#5149a5!important}
.msg .msg-content{display:flex!important;flex-direction:column!important;gap:4px!important;min-width:0!important;max-width:100%!important;padding:0!important;background:transparent!important;border:0!important;box-shadow:none!important;overflow:visible!important}
.msg .who{display:flex!important;align-items:center!important;gap:6px!important;margin:0 0 1px!important;padding:0 3px!important;font-size:10px!important;font-weight:750!important;letter-spacing:0!important;text-transform:none!important;color:#53627b!important}
.msg.agent .who{justify-content:flex-end!important;color:#635f98!important}
.msg .msg-text{display:block!important;width:fit-content!important;max-width:100%!important;padding:10px 13px!important;border:1px solid #e1e7f0!important;border-radius:15px 15px 15px 4px!important;background:#fff!important;color:#29364e!important;box-shadow:0 2px 7px rgba(25,39,65,.04)!important;overflow-wrap:anywhere!important;font-size:12px!important;line-height:1.65!important}
.msg.agent .msg-text{align-self:flex-end!important;border-color:#d9e2ff!important;border-radius:15px 15px 4px 15px!important;background:#eaf0ff!important;color:#283b63!important}
.msg.ai .msg-text{background:#f1efff!important;border-color:#e3ddfb!important}
.msg.note .msg-text{background:#fff7e4!important;border-color:#f0dfa9!important}
.msg.initial-concern .msg-text{border-left:3px solid #d59b35!important;background:#fffdf7!important}
.msg .msg-footer{display:flex!important;align-items:center!important;gap:5px!important;padding:0 4px!important;color:#8792a5!important;font-size:9px!important;line-height:1.3!important}
.msg.agent .msg-footer{justify-content:flex-end!important}
.msg .msg-footer i{font-size:9px!important;color:#9aa5b5!important}
.msg.is-grouped{margin-top:1px!important}
.msg.is-grouped .msg-avatar,.msg.is-grouped .who{visibility:hidden!important;height:0!important;margin:0!important;padding:0!important;overflow:hidden!important}
.msg.is-grouped .msg-text{border-top-left-radius:8px!important}
.msg.agent.is-grouped .msg-text{border-top-right-radius:8px!important;border-top-left-radius:15px!important}
.msg.system{max-width:100%!important}
.msg.system .msg-content{gap:0!important}
.msg.system .msg-text{width:fit-content!important;padding:7px 11px!important;border-radius:99px!important;background:#edf1f7!important;border-color:#e0e6ef!important;box-shadow:none!important;color:#66748a!important;font-size:10px!important;text-align:center!important}
.msg.system .msg-footer{display:none!important}
.msg .attachment-list,.msg .hc-attachment-preview{margin-top:4px!important}
.hc-handoff-brief-body{max-height:none!important;overflow:visible!important;padding:0!important;white-space:normal!important;border-top:1px solid #e6eaf2!important}
.hc-handoff-card{padding:14px!important;display:grid!important;gap:12px!important;background:linear-gradient(180deg,#fff,#fafbff)!important}
.hc-handoff-card-head{display:flex!important;align-items:flex-start!important;justify-content:space-between!important;gap:10px!important}
.hc-handoff-card-head strong{display:block!important;font-size:12px!important;color:#273958!important}
.hc-handoff-card-head small{display:block!important;margin-top:3px!important;font-size:9px!important;color:#7a879b!important}
.hc-handoff-meta-grid{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr))!important;gap:7px!important}
.hc-handoff-meta-item{min-width:0!important;padding:9px 10px!important;border:1px solid #e7ebf3!important;border-radius:9px!important;background:#fff!important}
.hc-handoff-meta-item small{display:block!important;margin-bottom:4px!important;color:#8a95a8!important;font-size:8px!important;font-weight:800!important;text-transform:uppercase!important;letter-spacing:.05em!important}
.hc-handoff-meta-item strong{display:block!important;color:#3d4b64!important;font-size:10px!important;line-height:1.45!important;overflow-wrap:anywhere!important}
.hc-handoff-section{padding:11px 12px!important;border:1px solid #e5eaf2!important;border-radius:11px!important;background:#fff!important}
.hc-handoff-section h4{display:flex!important;align-items:center!important;gap:7px!important;margin:0 0 7px!important;color:#394968!important;font-size:10px!important;font-weight:850!important;letter-spacing:.02em!important}
.hc-handoff-section h4 i{color:#635ce0!important}
.hc-handoff-section p{margin:0!important;color:#53627a!important;font-size:10px!important;line-height:1.6!important;white-space:pre-wrap!important;overflow-wrap:anywhere!important}
.hc-handoff-section.is-concern{border-left:3px solid #d9a447!important;background:#fffdf7!important}
.hc-handoff-stats{display:grid!important;grid-template-columns:repeat(5,minmax(0,1fr))!important;gap:6px!important}
.hc-handoff-stat{padding:8px 6px!important;border-radius:9px!important;background:#f5f7fc!important;text-align:center!important}
.hc-handoff-stat strong{display:block!important;color:#354665!important;font-size:16px!important}
.hc-handoff-stat small{display:block!important;color:#7d899d!important;font-size:8px!important}
.hc-handoff-grid{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:8px!important}.hc-handoff-analysis-grid{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:8px!important}.hc-handoff-section.is-ai-summary{background:#fbfcff!important;border-color:#e0e6f5!important}.hc-handoff-section.is-ai-summary h4{color:#4b53a3!important}
.hc-handoff-privacy{display:flex!important;align-items:center!important;gap:6px!important;padding:8px 10px!important;border-radius:8px!important;background:#fff8e8!important;color:#866016!important;font-size:9px!important}
.hc-agent-alert-control{position:relative!important;display:inline-flex!important;align-items:center!important}
#hcAgentAlertToggle{display:inline-flex!important;align-items:center!important;gap:7px!important;padding:9px 12px!important;border:1px solid #e0e5ef!important;border-radius:10px!important;background:#fff!important;color:#47536c!important;font:inherit!important;font-size:11px!important;font-weight:700!important;line-height:1.2!important;cursor:pointer!important;box-shadow:none!important}
#hcAgentAlertToggle:hover{border-color:#c9c5fa!important;background:#f8f7ff!important;color:#4e46ad!important}
#hcAgentAlertSettings{position:absolute!important;right:0!important;top:calc(100% + 9px)!important;z-index:99999!important;width:min(340px,calc(100vw - 24px))!important;padding:14px!important;border:1px solid #e0e5ef!important;border-radius:14px!important;background:#fff!important;box-shadow:0 16px 40px rgba(20,30,55,.2)!important;font:12px/1.45 system-ui,sans-serif!important;color:#253047!important}
#hcAgentAlertSettings[hidden]{display:none!important}
#hcAgentAlertSettings .hc-alert-volume{display:flex;align-items:center;gap:10px;margin:12px 0}
#hcAgentAlertSettings .hc-alert-volume input{flex:1;min-width:0}
#hcAgentAlertSettings .hc-alert-actions{display:flex;gap:7px;flex-wrap:wrap}
#hcAgentAlertSettings button{border:1px solid #dce2ec;border-radius:8px;padding:8px 10px;background:#f8f9fc;color:#344159;font:650 10px system-ui;cursor:pointer}
#hcAgentAlertSettings button.primary{background:#29265f;border-color:#29265f;color:#fff}
.hc-global-search{display:flex!important;align-items:center!important;gap:10px!important}
.hc-global-search input{flex:1!important;min-width:0!important}
.hc-global-search #globalSearchSubmit{display:inline-flex!important;align-items:center!important;gap:7px!important;min-height:34px!important;padding:0 13px!important;border:1px solid #e0e5ef!important;border-radius:9px!important;background:#fff!important;color:#4f5d74!important;font-size:10px!important;font-weight:750!important;cursor:pointer!important}
.hc-global-search #globalSearchSubmit:hover{border-color:#c8c3f7!important;background:#f7f6ff!important;color:#5148bd!important}
.hc-search-mode .side{display:none!important}
.hc-search-mode .main{grid-column:1/-1!important;width:100%!important}
.hc-search-mode .details{display:none!important}
.hc-global-search-page{height:100%!important;min-height:0!important;overflow:auto!important;padding:clamp(18px,3vw,34px)!important;background:#f6f7fb!important}
.hc-global-search-page[hidden]{display:none!important}
.hc-global-search-page-head{display:flex!important;align-items:flex-start!important;justify-content:space-between!important;gap:14px!important;margin:0 0 18px!important}
.hc-global-search-page-head h1{margin:4px 0!important;color:#202b41!important;font-size:23px!important;font-weight:800!important}
.hc-global-search-page-head p{margin:0!important;color:#788499!important;font-size:11px!important}
.hc-search-counts{display:flex!important;gap:8px!important;flex-wrap:wrap!important;margin-bottom:14px!important}
.hc-search-counts span{display:inline-flex!important;align-items:center!important;gap:6px!important;padding:7px 10px!important;border:1px solid #e5e9f1!important;border-radius:999px!important;background:#fff!important;color:#637088!important;font-size:10px!important;font-weight:700!important}
.hc-search-results{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:12px!important;align-content:start!important}
.hc-search-card{display:flex!important;align-items:flex-start!important;gap:12px!important;min-width:0!important;padding:15px!important;border:1px solid #e3e8f0!important;border-radius:13px!important;background:#fff!important;text-align:left!important;color:#2f3e57!important;text-decoration:none!important;box-shadow:0 3px 12px rgba(29,45,72,.035)!important;cursor:pointer!important;transition:transform .14s ease,box-shadow .14s ease!important}
.hc-search-card:hover{transform:translateY(-2px)!important;box-shadow:0 9px 22px rgba(29,45,72,.08)!important}
.hc-search-card-icon{display:grid!important;place-items:center!important;flex:0 0 36px!important;width:36px!important;height:36px!important;border-radius:11px!important;background:#eaf1ff!important;color:#4767ad!important;font-size:14px!important}
.hc-search-card--followup{background:#fffaf0!important;border-color:#f1dfb9!important}
.hc-search-card--followup .hc-search-card-icon{background:#ffefce!important;color:#95651c!important}
.hc-search-card--hck{background:#f3fbf7!important;border-color:#d5ece1!important}
.hc-search-card--hck .hc-search-card-icon{background:#ddf4e8!important;color:#1e805d!important}
.hc-search-card-main{min-width:0!important;flex:1!important}
.hc-search-card-main header{display:flex!important;align-items:flex-start!important;justify-content:space-between!important;gap:8px!important}
.hc-search-card-main strong{display:block!important;color:#2b3951!important;font-size:12px!important;line-height:1.4!important}
.hc-search-card-main p{margin:6px 0!important;color:#66748b!important;font-size:10px!important;line-height:1.5!important;overflow-wrap:anywhere!important}
.hc-search-card-main small{display:block!important;color:#8a95a8!important;font-size:9px!important;line-height:1.5!important}
.hc-search-kind{flex:0 0 auto!important;padding:4px 6px!important;border-radius:6px!important;background:#edf1f7!important;color:#66748a!important;font-size:8px!important;font-weight:850!important;text-transform:uppercase!important}
.hc-search-card--followup .hc-search-kind{background:#ffefce!important;color:#95651c!important}
.hc-search-card--hck .hc-search-kind{background:#ddf4e8!important;color:#1e805d!important}
.hc-search-empty{grid-column:1/-1!important;display:grid!important;justify-items:center!important;gap:8px!important;padding:48px 20px!important;border:1px dashed #d9e0ea!important;border-radius:14px!important;background:#fff!important;color:#748198!important;text-align:center!important}
.hc-search-empty i{color:#7068d8!important;font-size:23px!important}
.hc-search-empty strong{color:#34435c!important;font-size:13px!important}
.hc-search-empty span{font-size:10px!important}
.hc-private-note .hc-note-actions{display:flex;gap:6px;margin-top:8px}
.hc-private-note .hc-note-actions button{display:inline-flex;align-items:center;gap:5px;border:1px solid #e0e5ee;border-radius:7px;padding:5px 8px;background:#fff;color:#63718a;font-size:9px;font-weight:700;cursor:pointer}
.hc-private-note .hc-note-audit{display:flex;align-items:center;gap:5px;margin-top:7px;color:#8a93a4;font-size:9px}
.hc-private-note.is-deleted{background:#f7f8fa!important;border-style:dashed!important;color:#7d8799!important}
@media(max-width:760px){.hc-handoff-meta-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}.hc-handoff-grid,.hc-handoff-analysis-grid{grid-template-columns:1fr!important}.hc-handoff-stats{grid-template-columns:repeat(3,minmax(0,1fr))!important}.hc-search-results{grid-template-columns:1fr!important}.hc-global-search-page-head{flex-direction:column!important}.hc-global-search-page{padding:15px!important}.msg{max-width:98%!important}.msg .msg-text{font-size:11px!important}.hc-agent-alert-control{position:static!important}#hcAgentAlertSettings{right:8px!important;top:calc(100% + 7px)!important}}


/* v5: compact WhatsApp-like transcript metadata and note audit actions */
.msg .who{font-size:10px!important;font-weight:750!important;color:#586781!important;margin:0 0 5px!important;display:flex!important;align-items:center!important;gap:6px!important}
.msg .msg-avatar{width:28px!important;height:28px!important;min-width:28px!important;border-radius:50%!important;display:grid!important;place-items:center!important;background:#e9edfb!important;color:#5864a3!important;font-size:10px!important;font-weight:800!important}
.msg .msg-content{min-width:0!important}
.msg .msg-footer{display:flex!important;align-items:center!important;justify-content:flex-end!important;gap:5px!important;margin-top:6px!important;color:#8b96a8!important;font-size:9px!important;line-height:1.3!important}
.msg .msg-footer i{font-size:9px!important}
.msg .msg-footer time{font-size:9px!important}
.msg .msg-audit{font-size:9px!important;color:#8b7891!important;margin-top:5px!important}
.msg .hc-thread-note-actions{justify-content:flex-end!important;margin-top:5px!important}
.msg .hc-thread-note-actions button{font-size:9px!important;padding:3px 7px!important}

.hc-alerts-moved-to-header{position:static!important;inset:auto!important;z-index:auto!important;margin:0 6px 0 0!important;box-shadow:none!important;transform:none!important;align-self:center!important;flex:0 0 auto!important}

/* v143: explicit, accessible follow-up confirmation and clearer handoff content */
.hc-followup-confirm[hidden]{display:none!important}
.hc-followup-confirm{position:fixed;inset:0;z-index:100000;display:grid;place-items:center;padding:20px;background:rgba(15,23,42,.58);backdrop-filter:blur(5px)}
.hc-followup-dialog{width:min(520px,100%);background:#fff;border:1px solid #e4e8f0;border-radius:18px;box-shadow:0 28px 90px rgba(10,20,40,.28);overflow:hidden;color:#17243b}
.hc-followup-dialog-head{display:flex;align-items:flex-start;gap:13px;padding:22px 24px 16px}
.hc-followup-dialog-icon{width:44px;height:44px;flex:0 0 44px;display:grid;place-items:center;border-radius:13px;background:#eeedff;color:#554de8;font-size:19px}
.hc-followup-dialog h2{margin:0;color:#17243b;font-size:18px;font-weight:800;line-height:1.3}
.hc-followup-dialog-head p{margin:6px 0 0;color:#65738a;font-size:13px;line-height:1.55}
.hc-followup-confirm-details{margin:0 24px;padding:14px 15px;border:1px solid #e6eaf1;border-radius:12px;background:#f8faff}
.hc-followup-confirm-details strong{display:block;color:#33445f;font-size:12px;margin-bottom:5px}
.hc-followup-confirm-details p{margin:0;color:#66748a;font-size:12px;line-height:1.55}
.hc-followup-warning{display:flex;gap:9px;align-items:flex-start;margin:14px 24px 0;padding:11px 12px;border-radius:10px;background:#fff8e9;color:#805b16;font-size:11px;line-height:1.5}
.hc-followup-dialog-actions{display:flex;justify-content:flex-end;gap:9px;padding:20px 24px 22px}
.hc-followup-dialog-actions button{min-height:40px;padding:0 16px;border:1px solid #dce2ec;border-radius:9px;background:#fff;color:#40516b;font-size:12px;font-weight:750;cursor:pointer}
.hc-followup-dialog-actions .is-confirm{border-color:#554de8;background:#554de8;color:#fff;box-shadow:0 4px 10px rgba(85,77,232,.18)}
.hc-followup-dialog-actions button:focus-visible{outline:3px solid rgba(85,77,232,.25);outline-offset:2px}
@media(max-width:520px){.hc-followup-confirm{padding:12px}.hc-followup-dialog-head{padding:18px 18px 14px}.hc-followup-confirm-details{margin:0 18px}.hc-followup-warning{margin:12px 18px 0}.hc-followup-dialog-actions{padding:17px 18px 18px}}

/* v143: enforce readable follow-up summary layout in the agent workspace */
.hc-handoff-brief-panel{margin:12px 16px 0!important;border:1px solid #dce4f0!important;border-radius:15px!important;background:#f8faff!important;box-shadow:0 8px 22px rgba(24,39,75,.055)!important}
.hc-handoff-brief-panel>summary{min-height:48px!important;padding:12px 16px!important;background:#f8faff!important}
.hc-handoff-brief-panel>summary>span{font-size:13px!important;color:#263752!important}
.hc-handoff-brief-panel>summary>small{font-size:10px!important}
.hc-handoff-brief-body{max-height:none!important;overflow:visible!important;padding:0!important;white-space:normal!important;border-top:1px solid #e3e9f2!important}
.hc-handoff-card{display:grid!important;gap:14px!important;padding:17px!important;background:#f8faff!important}
.hc-handoff-card-head{display:flex!important;align-items:center!important;justify-content:space-between!important;gap:12px!important;padding-bottom:12px!important;border-bottom:1px solid #e1e7f1!important}
.hc-handoff-card-head strong{font-size:15px!important;color:#1f2f49!important}.hc-handoff-card-head small{font-size:11px!important;color:#718098!important}
.hc-handoff-meta-grid{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr))!important;gap:9px!important}.hc-handoff-meta-item{padding:11px 12px!important;border:1px solid #e3e9f2!important;border-radius:10px!important;background:#fff!important}.hc-handoff-meta-item small{display:block!important;margin-bottom:6px!important;font-size:10px!important;color:#77849a!important}.hc-handoff-meta-item strong{display:block!important;font-size:12px!important;line-height:1.5!important;color:#2c3b54!important;overflow-wrap:anywhere!important}
.hc-handoff-section{padding:14px 15px!important;border:1px solid #e3e9f2!important;border-radius:11px!important;background:#fff!important}.hc-handoff-section h4{display:flex!important;align-items:center!important;gap:8px!important;margin:0 0 9px!important;font-size:12px!important;color:#33445f!important}.hc-handoff-section h4 i{margin:0!important;color:#625ce0!important}.hc-handoff-section p{margin:0!important;font-size:13px!important;line-height:1.65!important;color:#53627a!important;white-space:pre-wrap!important;overflow-wrap:anywhere!important}.hc-handoff-section.is-concern{border-left:4px solid #d7a33d!important;background:#fffdf7!important}
.hc-handoff-stats{display:grid!important;grid-template-columns:repeat(5,minmax(0,1fr))!important;gap:8px!important;margin:0 0 10px!important}.hc-handoff-stat{display:flex!important;flex-direction:column!important;align-items:center!important;justify-content:center!important;gap:5px!important;min-width:0!important;padding:10px 7px!important;border:1px solid #e5eaf3!important;border-radius:9px!important;background:#f9faff!important;text-align:center!important}.hc-handoff-stat strong{display:block!important;font-size:20px!important;line-height:1.2!important;font-weight:850!important;color:#283954!important}.hc-handoff-stat small{display:block!important;font-size:10px!important;line-height:1.35!important;color:#738098!important;white-space:normal!important}.hc-handoff-grid,.hc-handoff-analysis-grid{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:10px!important}.hc-handoff-privacy{display:flex!important;gap:9px!important;padding:11px 13px!important;border:1px solid #e4e8f2!important;border-radius:9px!important;background:#f3f5fa!important;font-size:11px!important;line-height:1.55!important;color:#66748a!important}
@media(max-width:760px){.hc-handoff-card{padding:12px!important;gap:10px!important}.hc-handoff-meta-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}.hc-handoff-grid,.hc-handoff-analysis-grid{grid-template-columns:1fr!important}.hc-handoff-stats{grid-template-columns:repeat(3,minmax(0,1fr))!important}.hc-handoff-section p{font-size:12px!important}}
@media(max-width:420px){.hc-handoff-meta-grid{grid-template-columns:1fr!important}.hc-handoff-stats{grid-template-columns:repeat(2,minmax(0,1fr))!important}.hc-handoff-card-head{align-items:flex-start!important}}
</style>
<style id="hc-agent-kapture-workspace-v131">
:root{--hc-ink:#1e293b;--hc-muted:#758196;--hc-border:#e2e7ef;--hc-bg:#f3f5f8;--hc-blue:#2367a8;--hc-blue-dark:#164f87;--hc-panel:#fff;--hc-soft:#f6f8fb}
html,body{height:100%;overflow:hidden}body{background:var(--hc-bg);color:var(--hc-ink);font-family:Inter,"Segoe UI",Arial,sans-serif;font-size:13px}
.top{height:58px!important;min-height:58px!important;background:#17283d!important;color:#fff!important;border:0!important;border-bottom:1px solid #0f2034!important;box-shadow:0 2px 10px #14233725!important;padding:0 18px!important;z-index:30!important}
.top .brand{color:#fff!important;font-size:16px!important;letter-spacing:0!important}.top .brand:before{background:#45a3de!important;box-shadow:0 0 0 4px #45a3de20!important}.top .brand span{color:#a9bfd4!important}.top .agent{color:#e8eef5!important;gap:9px!important}.top .avatar{background:#2c547a!important;border:1px solid #4c7295!important;color:#fff!important;width:32px!important;height:32px!important}
.top .btn{background:#233d58!important;color:#f3f7fb!important;border:1px solid #385571!important;border-radius:5px!important;padding:7px 10px!important;font-size:11px!important}.top .availability-control{background:#213d57!important}.top .hc-connection-state{color:#c8d7e4!important}
.layout{height:calc(100dvh - 58px)!important;grid-template-columns:minmax(270px,304px) minmax(430px,1fr) minmax(310px,360px)!important;background:#fff!important;overflow:hidden!important}
.side{background:#f8fafc!important;border-right:1px solid #dce3ec!important}.side-heading{padding:18px 17px 12px!important;border-bottom:1px solid #e6ebf1!important}.side-heading h2{font-size:17px!important;color:#233247!important;letter-spacing:-.3px!important}.side-heading p{font-size:11px!important;color:#8a95a6!important}.inbox-stats{padding:10px 14px!important;gap:8px!important}.inbox-stat{background:#fff!important;border:1px solid #e5eaf1!important;border-radius:5px!important;box-shadow:none!important;padding:8px!important}.inbox-stat strong{font-size:16px!important;color:#233b56!important}.inbox-stat small{font-size:9px!important;text-transform:uppercase;letter-spacing:.05em;color:#8591a1!important}
.tabs{padding:10px 12px 0!important;gap:4px!important;border-bottom:1px solid #e4e9f0!important}.tab{border-radius:4px 4px 0 0!important;border:1px solid transparent!important;border-bottom:0!important;background:transparent!important;color:#68778b!important;font-size:10px!important;font-weight:700!important;padding:10px 6px!important;text-transform:uppercase;letter-spacing:.03em}.tab.active{background:#fff!important;color:#1e5f99!important;border-color:#dfe6ee!important;box-shadow:inset 0 2px 0 #2d83c4!important}
.tools{padding:11px 13px!important;border-bottom:1px solid #e4e9f0!important}.tools input{height:37px!important;border-radius:4px!important;border:1px solid #d8e0e9!important;background:#fff!important;font-size:11px!important}.list{padding:0 7px 14px!important;background:#f8fafc!important}.ticket{margin:0!important;padding:12px 10px!important;border:0!important;border-bottom:1px solid #e8edf3!important;border-radius:0!important;background:transparent!important;box-shadow:none!important;transform:none!important;transition:background .12s!important}.ticket:hover{background:#f0f5fa!important;border-color:#e8edf3!important}.ticket.sel{background:#eaf3fb!important;border-left:3px solid #2d80bd!important;padding-left:7px!important;border-color:#d9e7f3!important;box-shadow:none!important}.ticket strong{font-size:11px!important;color:#26374b!important}.ticket small{font-size:10px!important;line-height:1.45!important;color:#778598!important}.ticket .badge{border-radius:3px!important;font-size:8px!important;padding:3px 5px!important}
.main{background:#f2f4f7!important;min-width:0!important}.chathead{min-height:65px!important;padding:10px 18px!important;background:#fff!important;border-bottom:1px solid #dfe5ec!important;box-shadow:none!important}.chathead strong{font-size:14px!important;color:#26364b!important}.chathead .btn{border-radius:4px!important;font-size:10px!important}.chathead #close{background:#1f6b9f!important;color:#fff!important;border-color:#1f6b9f!important}.chathead #ticketMeta{font-size:10px!important;color:#7e8b9b!important}
.chatbody{padding:18px clamp(16px,2.5vw,34px)!important;gap:12px!important;background:#f2f4f7!important}.msg{max-width:min(780px,88%)!important;gap:8px!important}.msg-avatar{width:27px!important;height:27px!important;flex-basis:27px!important;border-radius:50%!important;font-size:10px!important}.msg-content{padding:10px 13px!important;border-radius:5px!important;box-shadow:0 1px 2px #17283d0b!important;font-size:12px!important;line-height:1.58!important}.msg.visitor .msg-content{background:#fff!important;border:1px solid #e1e6ed!important;border-top-left-radius:2px!important}.msg.agent .msg-content{background:#e8f2fa!important;border:1px solid #d4e4f0!important;color:#233b51!important;border-top-right-radius:2px!important}.msg.ai .msg-content{background:#f0effb!important;border:1px solid #e0def4!important;border-radius:5px!important}.msg.note .msg-content{background:#fff6df!important;border:1px solid #f1dda5!important}.who{font-size:9px!important;color:#7c8999!important;text-transform:uppercase;letter-spacing:.04em;margin-bottom:5px!important}.initial-concern .msg-content{border-left:3px solid #d59b35!important;background:#fffdf7!important}.initial-concern-label{color:#986716!important;font-weight:800!important}.chatbody .system-event{align-self:center}
.compose{position:relative!important;padding:10px 15px 13px!important;background:#fff!important;border-top:1px solid #dfe5ec!important;box-shadow:0 -2px 8px #1e293b08!important}.hc-compose-toolbar{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:9px}.hc-compose-modes,.hc-compose-actions{display:flex;align-items:center;gap:5px;flex-wrap:wrap}.hc-compose-mode{display:inline-flex;align-items:center;gap:6px;padding:7px 10px;border:1px solid transparent;border-radius:4px;background:transparent;color:#68788b;font-size:10px;font-weight:700;cursor:pointer}.hc-compose-mode.active{background:#eaf3fa;border-color:#d5e5f1;color:#1e6097}.hc-compose-mode[data-compose-mode=note].active{background:#fff4da;border-color:#f1dfb5;color:#946514}.hc-compose-actions .btn{padding:7px 9px!important;font-size:10px!important;border-radius:4px!important}.hc-quick-replies{height:30px;max-width:125px;border:1px solid #dce3eb;border-radius:4px;padding:0 7px;font-size:10px;color:#5c6a7c;background:#fff}.compose textarea{min-height:70px!important;max-height:160px!important;border:1px solid #d8e0e9!important;border-radius:4px!important;font-size:12px!important;box-shadow:none!important}.compose textarea:focus{border-color:#6ba5d0!important;box-shadow:0 0 0 2px #3988c31a!important}.assist{margin-top:7px!important;gap:5px!important}.assist .btn{padding:6px 8px!important;border-radius:4px!important;font-size:9px!important}.actions{margin-top:7px!important;justify-content:flex-end!important}.actions .primary{border-radius:4px!important;background:#21699f!important;border-color:#21699f!important;box-shadow:none!important;padding:8px 15px!important;font-size:10px!important}
.details{background:#fff!important;border-left:1px solid #dce3ec!important;padding:0 0 22px!important;box-shadow:none!important}.details-mobile-head{padding:13px 15px!important;border-bottom:1px solid #e4e9ef!important}.hc-context-heading{display:flex;align-items:center;gap:10px;padding:16px 15px 13px;border-bottom:1px solid #e7ebf0}.hc-customer-avatar{width:36px;height:36px;border-radius:50%;background:#e2eef7;color:#215d8f;display:grid;place-items:center;font-size:13px;font-weight:800}.hc-context-customer{min-width:0;flex:1;display:flex;flex-direction:column;gap:3px}.hc-context-customer strong{font-size:12px;color:#26384e;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.hc-context-customer small{font-size:10px;color:#8491a1;overflow-wrap:anywhere}.hc-context-tabs{position:sticky;top:0;z-index:2;display:flex;overflow:auto;gap:0;padding:0 9px;background:#fff;border-bottom:1px solid #dfe5ec;scrollbar-width:thin}.hc-context-tab{flex:0 0 auto;border:0;border-bottom:2px solid transparent;padding:11px 8px 9px;background:transparent;color:#718094;font-size:9px;font-weight:800;text-transform:uppercase;letter-spacing:.04em;cursor:pointer}.hc-context-tab.active{color:#1e669e;border-color:#2c83bd}.hc-context-tab span{display:inline-grid;place-items:center;min-width:15px;height:15px;margin-left:3px;border-radius:10px;background:#edf2f6;color:#607185;font-size:8px}.hc-context-pane{display:none;padding:13px 13px 22px}.hc-context-pane.active{display:block}.hc-pane-intro{padding:8px 2px 12px}.hc-pane-intro strong{font-size:12px;color:#26384d}.hc-pane-intro p{font-size:10px;line-height:1.5;color:#8793a2;margin:5px 0 0}.details .detail-title{font-size:9px!important;letter-spacing:.08em!important;color:#6c7d90!important;margin:12px 0 7px!important}.details .detail-card{border:1px solid #e2e8ef!important;border-radius:4px!important;background:#fff!important;margin-bottom:10px!important;padding:11px!important;box-shadow:none!important}.details .detail-row{font-size:10px!important;padding:7px 0!important;grid-template-columns:82px minmax(0,1fr)!important}.details .detail-row strong{color:#2b3d52!important;font-weight:650!important;overflow-wrap:anywhere}.details .detail-row span:first-child{color:#8591a0!important}.details .btn{border-radius:4px!important;font-size:10px!important}.details .btn.primary{background:#21699f!important;border-color:#21699f!important;color:#fff!important}.hc-field-label{display:block;margin:8px 0 5px;color:#77879a;font-size:9px;font-weight:800;text-transform:uppercase;letter-spacing:.04em}.hc-context-input{width:100%;height:34px;border:1px solid #dce4ec;border-radius:4px;background:#fff;color:#293b50;padding:0 9px;font-size:11px}.hc-save-context{width:100%;margin-top:10px!important}.hc-private-notes{display:flex;flex-direction:column;gap:8px}.hc-private-note{padding:10px;border:1px solid #f1dfb3;border-left:3px solid #daa13d;border-radius:4px;background:#fffaf0}.hc-private-note header{display:flex;justify-content:space-between;gap:8px;color:#86601c;font-size:9px;font-weight:800}.hc-private-note time{font-size:9px;color:#a18b60;font-weight:500}.hc-private-note p{margin:7px 0 0;color:#594b32;font-size:11px;line-height:1.6;white-space:pre-wrap;overflow-wrap:anywhere}.hc-private-empty{padding:18px 12px;border:1px dashed #dce3ea;border-radius:4px;text-align:center;color:#8a96a4;font-size:10px}.hc-side-item{width:100%;text-align:left;border:1px solid #e2e8ef;border-radius:4px;background:#fff;padding:10px;margin:0 0 7px;cursor:pointer}.hc-side-item strong{display:block;font-size:10px;color:#2e4157}.hc-side-item small{display:block;margin-top:4px;font-size:9px;color:#8592a2}.hc-side-thread-messages{max-height:50vh;overflow:auto;display:flex;flex-direction:column;gap:9px;padding:12px 0}.hc-side-message{padding:9px 11px;border:1px solid #e0e7ee;border-radius:4px;background:#f7f9fb}.hc-side-message strong{font-size:9px;color:#1e669e}.hc-side-message time{float:right;font-size:8px;color:#8b97a5}.hc-side-message p{white-space:pre-wrap;overflow-wrap:anywhere;font-size:11px;line-height:1.5;margin:6px 0 0;color:#37485c}.hc-activity-list{display:flex;flex-direction:column;gap:0;border-left:1px solid #d9e2eb;margin:3px 0 15px 5px;padding-left:13px}.hc-activity-item{position:relative;padding:0 0 13px}.hc-activity-item:before{content:"";position:absolute;left:-18px;top:3px;width:7px;height:7px;border-radius:50%;background:#3485b8;border:2px solid #fff;box-shadow:0 0 0 1px #bed2e2}.hc-activity-item strong{display:block;font-size:10px;color:#364a60}.hc-activity-item small{font-size:9px;color:#8a96a5}.hc-activity-item p{font-size:10px;color:#637286;line-height:1.45;margin:4px 0 0;white-space:pre-wrap}.hc-new-side-inline{width:100%;margin-top:4px!important}
.hc-crm-modal[hidden]{display:none!important}.hc-crm-modal{position:fixed;inset:0;z-index:100000;display:grid;place-items:center;padding:18px}.hc-crm-backdrop{position:absolute;inset:0;background:#10233899;backdrop-filter:blur(2px)}.hc-crm-dialog{position:relative;width:min(520px,100%);max-height:min(90dvh,780px);overflow:auto;padding:18px;background:#fff;border:1px solid #dfe6ee;border-radius:7px;box-shadow:0 22px 80px #10233840}.hc-crm-dialog header{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;padding-bottom:12px;border-bottom:1px solid #e7ecf1}.hc-crm-dialog header small{font-size:9px;letter-spacing:.1em;font-weight:800;color:#2a78ad}.hc-crm-dialog h3{font-size:17px;margin:4px 0 0;color:#25394e}.hc-crm-dialog>p{font-size:11px;line-height:1.55;color:#7b8998;margin:13px 0}.hc-crm-dialog label{display:block;margin:12px 0 5px;color:#66788b;font-size:10px;font-weight:800}.hc-crm-dialog input,.hc-crm-dialog select,.hc-crm-dialog textarea{width:100%;border:1px solid #dbe3eb;border-radius:4px;padding:10px;font:12px Inter,system-ui;color:#293b50;background:#fff}.hc-crm-dialog textarea{resize:vertical;line-height:1.5}.hc-crm-dialog footer{display:flex;justify-content:flex-end;gap:8px;margin-top:14px;padding-top:12px;border-top:1px solid #e7ecf1}.hc-crm-dialog footer button{border:1px solid #d7e0e9;border-radius:4px;padding:8px 12px;background:#fff;color:#5d6d7e;font-size:10px;font-weight:700;cursor:pointer}.hc-crm-dialog footer button.primary{background:#21699f;border-color:#21699f;color:#fff}.hc-side-thread-dialog{width:min(640px,100%)}.hc-side-thread-messages{min-height:80px}
.hc-conversion-success{border-radius:4px!important}.details-scrim{z-index:40!important}
@media(max-width:1180px){.layout{grid-template-columns:minmax(260px,300px) minmax(0,1fr)!important}.details{position:fixed!important;right:0!important;top:58px!important;bottom:0!important;width:min(390px,92vw)!important;z-index:50!important;box-shadow:-15px 0 40px #152b4320!important}.layout.details-open .details{transform:translateX(0)!important}.layout:not(.details-open) .details{transform:translateX(105%)!important}.details-scrim{display:none}.layout.details-open .details-scrim{display:block}}
@media(max-width:760px){html,body{overflow:hidden!important}.top{height:56px!important;min-height:56px!important;padding:0 10px!important}.top .agent>span#connectionStatus{display:none!important}.top .agent>span:not(.avatar):not(#connectionStatus){display:inline!important;max-width:72px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:9px}.top .agent .btn:not(.availability-control){display:inline-flex!important;padding:6px 8px!important;font-size:0!important}.top .agent .btn:not(.availability-control) i{font-size:12px!important}.hc-top-nav{display:flex!important}.hc-top-nav a{font-size:0!important;padding:7px 8px!important}.hc-top-nav a i{font-size:12px!important}.layout{height:calc(100dvh - 56px)!important;grid-template-columns:minmax(0,1fr)!important}.side{width:100%;min-width:0}.layout.open .side{display:none!important}.layout.open .main{display:flex!important;height:calc(100dvh - 56px)!important}.main{display:none}.chathead{min-height:58px!important;padding:8px 10px!important}.chathead>div:last-child{display:flex;gap:4px}.chathead .btn{padding:7px!important}.chatbody{padding:11px 9px!important}.msg{max-width:98%!important}.msg-content{max-width:calc(100% - 32px)!important;padding:9px 10px!important;font-size:11px!important}.compose{padding:8px 8px calc(8px + env(safe-area-inset-bottom))!important}.hc-compose-toolbar{align-items:flex-start}.hc-compose-actions{width:100%}.hc-compose-actions .btn{flex:1;justify-content:center}.hc-quick-replies{max-width:none;flex:1}.assist .btn{font-size:8px!important}.details{top:56px!important}.hc-context-tabs{padding:0 5px}.hc-context-tab{padding:10px 6px;font-size:8px}.hc-crm-dialog{padding:14px}.hc-crm-modal{padding:9px}}
@media(min-width:1181px) and (max-width:1350px){.layout{grid-template-columns:270px minmax(400px,1fr) 318px!important}.details{font-size:12px}}
</style>

<style id="hc-agent-kapture-specificity-fixes-v131">
body:not(.hc-agent-dark) .top{height:58px!important;min-height:58px!important;padding:0 18px!important;background:#17283d!important;color:#fff!important;border:0!important;box-shadow:0 2px 10px #14233725!important}
body:not(.hc-agent-dark) .top .brand,body:not(.hc-agent-dark) .top .agent{color:#fff!important}
body:not(.hc-agent-dark) .layout{height:calc(100dvh - 58px)!important;min-height:0!important;grid-template-columns:minmax(270px,304px) minmax(430px,1fr) minmax(310px,360px)!important;gap:0!important;padding:0!important;overflow:hidden!important;border-radius:0!important}
body:not(.hc-agent-dark) .side{background:#f8fafc!important;border:0!important;border-right:1px solid #dce3ec!important;border-radius:0!important}
body:not(.hc-agent-dark) .side-heading{padding:18px 17px 12px!important;background:#f8fafc!important}
body:not(.hc-agent-dark) .tabs{display:flex!important;gap:4px!important;padding:10px 12px 0!important;background:#f8fafc!important}
body:not(.hc-agent-dark) .tab{min-width:0!important;flex:1 1 0!important;border-radius:4px 4px 0 0!important;padding:10px 5px!important;font-size:9px!important;background:transparent!important;color:#68778b!important}
body:not(.hc-agent-dark) .tab.active{background:#fff!important;color:#1e5f99!important;border-color:#dfe6ee!important}
body:not(.hc-agent-dark) .main{background:#f2f4f7!important;border-radius:0!important}
body:not(.hc-agent-dark) .chathead{min-height:65px!important;padding:10px 18px!important;border-radius:0!important}
body:not(.hc-agent-dark) .chatbody{padding:18px clamp(16px,2.5vw,34px)!important;background:#f2f4f7!important}
body:not(.hc-agent-dark) .compose{padding:10px 15px 13px!important;background:#fff!important;border-radius:0!important}
body:not(.hc-agent-dark) .compose textarea{min-height:70px!important;max-height:160px!important;font-size:12px!important}
body:not(.hc-agent-dark) .details{display:flex!important;flex-direction:column!important;position:relative!important;inset:auto!important;width:auto!important;height:100%!important;max-height:100%!important;transform:none!important;visibility:visible!important;border-radius:0!important;border-left:1px solid #dce3ec!important;padding:0 0 22px!important;overflow-y:auto!important;background:#fff!important;box-shadow:none!important}
body:not(.hc-agent-dark) .layout:not(.open) .details{display:none!important}
body:not(.hc-agent-dark) .layout:not(.details-collapsed) .details{grid-column:3!important}
body:not(.hc-agent-dark) .layout:not(.details-collapsed) .main{grid-column:2!important}
body:not(.hc-agent-dark) .details .detail-title{font-size:9px!important;letter-spacing:.08em!important;color:#6c7d90!important;margin:12px 0 7px!important}
body:not(.hc-agent-dark) .details .detail-card{border:1px solid #e2e8ef!important;border-radius:4px!important;background:#fff!important;margin-bottom:10px!important;padding:11px!important;box-shadow:none!important}
body:not(.hc-agent-dark) .details .detail-row{font-size:10px!important;padding:7px 0!important;grid-template-columns:82px minmax(0,1fr)!important}
body:not(.hc-agent-dark) .details .btn{border-radius:4px!important;font-size:10px!important}
@media(max-width:1180px){body:not(.hc-agent-dark) .layout{grid-template-columns:minmax(260px,300px) minmax(0,1fr)!important;padding:0!important;gap:0!important}body:not(.hc-agent-dark) .layout .details{position:fixed!important;top:58px!important;right:0!important;bottom:0!important;width:min(390px,92vw)!important;height:auto!important;max-height:none!important;z-index:52!important;transform:translateX(105%)!important;visibility:hidden!important;border-radius:0!important;box-shadow:-15px 0 40px #152b4320!important}body:not(.hc-agent-dark) .layout.details-open .details{transform:translateX(0)!important;visibility:visible!important}body:not(.hc-agent-dark) .layout.details-open .details-scrim{display:block!important;position:fixed!important;inset:58px 0 0!important;z-index:51!important;background:#10233855!important}}
@media(max-width:760px){body:not(.hc-agent-dark) .top{height:56px!important;min-height:56px!important;padding:0 10px!important}body:not(.hc-agent-dark) .layout{height:calc(100dvh - 56px)!important;grid-template-columns:minmax(0,1fr)!important;padding:0!important;gap:0!important}body:not(.hc-agent-dark) .layout.open .side{display:none!important}body:not(.hc-agent-dark) .layout.open .main{display:flex!important;grid-column:1!important;height:100%!important}body:not(.hc-agent-dark) .layout:not(.open) .main{display:none!important}body:not(.hc-agent-dark) .layout .details{top:56px!important;width:calc(100vw - 14px)!important;max-width:410px!important}body:not(.hc-agent-dark) .layout.details-open .details-scrim{inset:56px 0 0!important}body:not(.hc-agent-dark) .side,body:not(.hc-agent-dark) .main{border-radius:0!important}}
</style>

<style id="hc-agent-event-alert-preferences">
#hcAgentAlertSettings .hc-alert-event-select{display:grid;gap:5px;margin:9px 0;color:#5e6a80;font-size:10px;font-weight:700}
#hcAgentAlertSettings .hc-alert-event-select select{width:100%;min-height:34px;padding:6px 8px;border:1px solid #dfe5ef;border-radius:8px;background:#fff;color:#34445d;font-size:11px}
#hcAgentAlertSettings .hc-alert-event-select select:focus-visible{outline:3px solid #6258c522;border-color:#8178db}
</style></head><body><main class="auth"><div class="brand"><span class="mark">✦</span><span><?php echo esc_html(get_bloginfo('name')); ?><small style="display:block;color:#8790a2;font-size:11px;font-weight:500">HelpCenter Agent Access</small></span></div><span class="eyebrow">SECURE AGENT PORTAL</span><h1><?php echo esc_html($title); ?></h1><p class="muted"><?php echo esc_html($subtitle); ?></p><?php echo $body; ?><div class="links"><a href="<?php echo esc_url(home_url('/support-agent/login/')); ?>">Back to agent sign in</a></div></main></body></html><?php }
    private static function forgot_password_page(){ $message='';$error='';if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['hc_agent_forgot_nonce'])&&wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['hc_agent_forgot_nonce'])),'hc_agent_forgot')){$login=sanitize_text_field(wp_unslash($_POST['user_login']??''));$user=get_user_by('login',$login);if(!$user&&is_email($login))$user=get_user_by('email',$login);if($user&&(in_array('hc_support_agent',(array)$user->roles,true)||in_array('hc_support_manager',(array)$user->roles,true))){$r=retrieve_password($user->user_login);if(is_wp_error($r))$error=$r->get_error_message();else $message='If the account exists and can receive email, a secure reset link has been sent.';}else $message='If the account exists and can receive email, a secure reset link has been sent.';} $body='';if($error)$body.='<div class="notice error">'.esc_html($error).'</div>';if($message)$body.='<div class="notice">'.esc_html($message).'</div>';$body.='<form method="post">'.wp_nonce_field('hc_agent_forgot','hc_agent_forgot_nonce',true,false).'<label for="agent-login">Login ID or work email</label><input id="agent-login" name="user_login" autocomplete="username" required placeholder="Enter your Login ID or email"><button type="submit">Send password reset link</button></form>';self::auth_card('Reset your password','Enter your agent Login ID or work email. We will send a secure reset link if the account is eligible.',$body); }
    private static function reset_password_page(){ $key=sanitize_text_field(wp_unslash($_GET['key']??$_POST['key']??''));$login=sanitize_text_field(wp_unslash($_GET['login']??$_POST['login']??''));$user=check_password_reset_key($key,$login);$error='';$message='';if(is_wp_error($user))$error='This password reset link is invalid or has expired. Request a new link.';elseif(!(in_array('hc_support_agent',(array)$user->roles,true)||in_array('hc_support_manager',(array)$user->roles,true)))$error='This reset link is not for an agent account.';elseif($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['hc_agent_reset_nonce'])&&wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['hc_agent_reset_nonce'])),'hc_agent_reset')){$pass=(string)wp_unslash($_POST['pass1']??'');$confirm=(string)wp_unslash($_POST['pass2']??'');if(strlen($pass)<12)$error='Use a password with at least 12 characters.';elseif($pass!==$confirm)$error='The passwords do not match.';else{reset_password($user,$pass);$message='Your password has been updated. You can now sign in.';}}$body='';if($error)$body.='<div class="notice error">'.esc_html($error).'</div>';if($message)$body.='<div class="notice">'.esc_html($message).'</div>';if(!is_wp_error($user)&&!$message&&(in_array('hc_support_agent',(array)$user->roles,true)||in_array('hc_support_manager',(array)$user->roles,true)))$body.='<form method="post"><input type="hidden" name="key" value="'.esc_attr($key).'"><input type="hidden" name="login" value="'.esc_attr($login).'">'.wp_nonce_field('hc_agent_reset','hc_agent_reset_nonce',true,false).'<label>New password</label><input type="password" name="pass1" minlength="12" autocomplete="new-password" required><label>Confirm new password</label><input type="password" name="pass2" minlength="12" autocomplete="new-password" required><button type="submit">Update password</button></form>';self::auth_card('Choose a new password','Create a strong password for your HelpCenter agent account.',$body); }
    private static function login_page() {
        if (is_user_logged_in() && self::agent()) { wp_safe_redirect(home_url('/support-agent/')); exit; }
        $error='';
        if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['hc_agent_login_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['hc_agent_login_nonce'])),'hc_agent_login')) {
            $login=sanitize_text_field(wp_unslash($_POST['login']??''));
            $pass=(string)wp_unslash($_POST['password']??'');
            $user=wp_signon(array('user_login'=>$login,'user_password'=>$pass,'remember'=>true),is_ssl());
            if (is_wp_error($user)) $error='Login ID or password is incorrect.';
            elseif (!self::user_has_helpcenter_access((int)$user->ID,false)) { wp_logout(); $error='This account is not an enabled support-agent account.'; }
            else { wp_safe_redirect(home_url('/support-agent/')); exit; }
        }
        $body='';
        if($error)$body.='<div class="notice error">'.esc_html($error).'</div>';
        $body.='<form method="post">'.wp_nonce_field('hc_agent_login','hc_agent_login_nonce',true,false).'<label for="agent-login">Login ID</label><input id="agent-login" name="login" autocomplete="username" required placeholder="Your agent Login ID"><label for="agent-password">Password</label><input id="agent-password" type="password" name="password" autocomplete="current-password" required placeholder="Your password"><label style="display:flex;align-items:center;gap:8px;font-weight:500"><input type="checkbox" name="remember" value="1" checked style="width:16px;height:16px"> Keep me signed in</label><button type="submit">Sign in to Agent Desk</button><div class="links"><a href="'.esc_url(home_url('/support-agent/forgot-password/')).'">Forgot password?</a></div></form>';
        self::auth_card('Welcome back','Sign in with the Login ID and password provided by your HelpCenter administrator.',$body);
    }
    private static function portal_page() {
        if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
        nocache_headers();
        if (!headers_sent()) header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
        $u=wp_get_current_user(); global $wpdb; $presence_table=$wpdb->prefix.'hc_ai_support_presence'; $presence_row=$wpdb->get_row($wpdb->prepare("SELECT is_available,last_seen,force_logged_out FROM {$presence_table} WHERE user_id=%d",(int)$u->ID)); $initial_available=$presence_row&&!empty($presence_row->is_available)&&empty($presence_row->force_logged_out)&&self::is_presence_fresh($presence_row->last_seen); $nonce=wp_create_nonce('hc_agent_portal'); $hck_nonce=wp_create_nonce('hck_nonce'); $ajax=admin_url('admin-ajax.php');
        $route_ticket = absint(get_query_var('hc_agent_ticket'));
        $route_tab = sanitize_key(get_query_var('hc_agent_tab'));
        $route_view = sanitize_key(get_query_var('hc_agent_view'));
        $request_path = (string) wp_parse_url(wp_unslash($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        if (!$route_ticket && preg_match('#/support-agent/ticket/([0-9]+)/?$#', $request_path, $route_match)) {
            $route_ticket = absint($route_match[1]);
        }
        if (!$route_tab && preg_match('#/support-agent/queue/(assigned|closed|created)/?$#', $request_path, $route_match)) {
            $route_tab = sanitize_key($route_match[1]);
        }
        if (!$route_view && preg_match('#/support-agent/(search|profile)/?$#', $request_path, $route_match)) {
            $route_view = sanitize_key($route_match[1]);
        }
        ?><!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Support Agent Workspace</title><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css"><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap"><style id="hc-agent-workspace-v134">
:root{--hc-ink:#17243a;--hc-muted:#748198;--hc-border:#e2e7f0;--hc-bg:#f5f7fb;--hc-panel:#fff;--hc-primary:#625cf5;--hc-primary-dark:#5148e8;--hc-primary-soft:#f0efff;--hc-navy:#111d34;--hc-green:#0f9f6e;--hc-red:#d84c59;--hc-amber:#bf8427}
*{box-sizing:border-box}html,body{height:100%;margin:0;overflow:hidden}body{background:var(--hc-bg);color:var(--hc-ink);font:13px/1.45 Inter,"Segoe UI",Arial,sans-serif;-webkit-font-smoothing:antialiased}button,input,select,textarea{font:inherit}button{cursor:pointer}.hidden,[hidden]{display:none!important}
.top{height:60px;min-height:60px;display:flex;align-items:center;gap:20px;padding:0 22px;background:#fff;border-bottom:1px solid var(--hc-border);position:relative;z-index:60}.hc-top-brand{display:flex;align-items:center;gap:13px}.agent-home-link{display:flex;align-items:center;gap:9px;color:var(--hc-ink);text-decoration:none;font-size:15px;font-weight:850}.agent-home-link i{width:30px;height:30px;display:grid;place-items:center;border-radius:8px;background:var(--hc-primary);color:#fff}.hc-top-brand>span{padding-left:13px;border-left:1px solid var(--hc-border);color:var(--hc-muted);font-size:11px}.hc-top-nav{height:100%;display:flex;align-items:center}.hc-top-nav a{display:flex;align-items:center;gap:8px;color:#53627a;text-decoration:none;font-size:11px;font-weight:750;padding:9px 12px;border:1px solid var(--hc-border);border-radius:7px}.agent{display:flex;align-items:center;gap:10px;margin-left:auto;color:#41516a;font-size:11px}.avatar{width:31px;height:31px;display:grid;place-items:center;border-radius:50%;background:var(--hc-primary-soft);color:var(--hc-primary);font-weight:800}.btn{min-height:32px;display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:7px 11px;border:1px solid #dce2ed;border-radius:7px;background:#fff;color:#53627a;font-size:10px;font-weight:700;text-decoration:none}.btn:hover{border-color:#c7c8ff;background:#f8f8ff;color:var(--hc-primary)}.btn.primary,.actions .primary{background:var(--hc-primary);border-color:var(--hc-primary);color:#fff}.availability-control{min-height:32px;padding:5px 10px;border-radius:18px;color:#77849a;background:#fff}.availability-control[aria-checked=true]{color:#087c58;border-color:#bce8d8;background:#f1fbf7}.availability-switch-track{width:25px;height:14px;display:inline-flex;align-items:center;padding:2px;border-radius:20px;background:#cbd3df}.availability-switch-thumb{width:10px;height:10px;border-radius:50%;background:#fff;transition:transform .15s}.availability-control[aria-checked=true] .availability-switch-track{background:#12a474}.availability-control[aria-checked=true] .availability-switch-thumb{transform:translateX(11px)}.hc-connection-state{display:none!important}
.hc-global-search{height:48px;display:flex;align-items:center;gap:10px;padding:0 22px;background:#fff;border-bottom:1px solid var(--hc-border)}.hc-global-search>i{color:#8a96a8}.hc-global-search input{width:min(680px,75vw);height:33px;border:1px solid #e1e6ef;border-radius:7px;padding:0 11px;outline:none;font-size:11px}.hc-global-search input:focus{border-color:#aaa7ff;box-shadow:0 0 0 3px #625cf51a}.hc-global-search>span{font-size:9px;color:#8b96a7}
.layout{height:calc(100dvh - 146px);min-height:0;display:grid;grid-template-columns:270px minmax(420px,1fr) 330px;overflow:hidden;background:#fff}.side,.main,.details{min-width:0;min-height:0;overflow:hidden}.side{display:flex;flex-direction:column;background:#fff;border-right:1px solid var(--hc-border)}.side-heading{min-height:76px;display:flex;align-items:center;justify-content:space-between;padding:14px 15px;border-bottom:1px solid #edf0f5}.eyebrow{display:block;color:var(--hc-primary);font-size:9px;font-weight:850;letter-spacing:.12em}.side-heading h2{margin:4px 0 2px;font-size:16px}.side-heading p{margin:0;color:#8793a5;font-size:10px}.icon-btn{width:34px;height:34px;display:grid;place-items:center;border:1px solid #e1e6ef;border-radius:7px;background:#fff;color:#64738a}.inbox-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:7px;padding:10px}.inbox-stat{display:grid;grid-template-columns:7px 1fr;gap:3px 6px;padding:8px 7px;border:1px solid #e7eaf1;border-radius:7px}.inbox-stat strong{font-size:15px}.inbox-stat small{grid-column:2;color:#7a879b;font-size:9px}.stat-dot{width:7px;height:7px;border-radius:50%;background:#7c73f6}.stat-dot.green{background:#19ad7a}.stat-dot.blue{background:#4b9cf0}.tabs{display:flex;gap:5px;padding:0 10px 10px;border-bottom:1px solid #edf0f5}.tab{flex:1;min-height:35px;display:flex;align-items:center;justify-content:center;gap:6px;padding:6px 4px;border:1px solid transparent;border-radius:7px;background:#fff;color:#65738a;font-size:9px;font-weight:750}.tab.active{border-color:#dedcff;background:var(--hc-primary-soft);color:var(--hc-primary)}.list{min-height:0;flex:1;overflow:auto;padding:5px 7px 12px;overscroll-behavior:contain}.ticket{display:block;margin:3px 1px;padding:10px;border:1px solid transparent;border-bottom-color:#edf0f5;border-radius:7px;background:#fff;cursor:pointer}.ticket:hover{background:#fafaff}.ticket.sel{background:#f2f1ff;border-color:#dcd9ff;box-shadow:inset 3px 0 var(--hc-primary)}.ticket strong{font-size:10px}.ticket small{display:block;margin-top:4px;color:#758198;font-size:9px;line-height:1.4;overflow-wrap:anywhere}.ticket .badge{padding:3px 6px;border-radius:20px;background:#f0f2f6;color:#69758a;font-size:8px}.priority-dot{width:6px;height:6px;display:inline-block;margin-right:5px;border-radius:50%;background:#5794da}.priority-dot.priority-low{background:#45a57e}.priority-dot.priority-high{background:#df9d3f}.priority-dot.priority-urgent{background:#d9535e}.unread-pill{display:inline-flex;align-items:center;gap:4px;color:#5148e8;font-weight:800}.unread-pill:before{content:"";width:6px;height:6px;border-radius:50%;background:#625cf5}
.main{display:flex;flex-direction:column;background:#f5f6fb}.home-overview{height:100%;min-height:0;overflow:auto;padding:22px 24px 28px;overscroll-behavior:contain}.home-welcome{display:flex;align-items:center;justify-content:space-between;gap:18px;padding:20px 22px;border:1px solid transparent;border-radius:10px;background:linear-gradient(112deg,#172a4d 0%,#273e75 52%,#5148a7 100%);color:#fff}.home-welcome .eyebrow{color:#c6ccff}.home-welcome h1{color:#fff}.home-welcome p{color:#d8e0f5}.home-welcome h1{margin:5px 0;font-size:21px;letter-spacing:-.5px}.home-welcome p{margin:0;color:var(--hc-muted);font-size:11px}.home-metrics{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:16px 0 22px}.home-metrics article{min-height:98px;padding:14px 15px;border:1px solid #e5e8f1;border-radius:9px;background:#fff}.home-metrics article span{display:flex;align-items:center;gap:7px;color:#65738a;font-size:10px;font-weight:700}.home-metrics article span i{color:var(--hc-primary)}.home-metrics article strong{display:block;margin:8px 0 1px;font-size:23px}.home-metrics article small{color:#8a96a8;font-size:9px}.home-list-head{display:flex;align-items:end;justify-content:space-between;margin:0 0 10px}.home-list-head h2{margin:0;font-size:15px}.home-list-head p{margin:3px 0 0;color:var(--hc-muted);font-size:10px}.home-list-head>span{color:#7c8799;font-size:10px}.home-ticket-list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.home-ticket-card{display:block;width:100%;text-align:left;padding:13px 14px;border:1px solid #e3e7ef;border-radius:8px;background:#fff;color:var(--hc-ink);cursor:pointer}.home-ticket-card:hover{border-color:#c9c7ff;background:#fcfbff}.home-ticket-card header{display:flex;justify-content:space-between;gap:10px}.home-ticket-card strong{font-size:11px}.home-ticket-card p{margin:7px 0;color:#647188;font-size:10px;line-height:1.5}.home-ticket-card footer{display:flex;justify-content:space-between;gap:8px;color:#8591a3;font-size:9px}.home-empty{grid-column:1/-1;padding:35px;text-align:center;color:#8793a5;border:1px dashed #dce2ed;border-radius:8px;background:#fff}.layout.home-mode{grid-template-columns:270px minmax(0,1fr)}.layout.home-mode .details{display:none}.layout.home-mode .side .list{display:none}.layout.home-mode .side .inbox-stats{display:none}.layout.home-mode .side .tabs{border-bottom:0}.layout.home-mode #workspace,.layout.home-mode #blank{display:none!important}.layout.ticket-mode{grid-template-columns:245px minmax(390px,1fr) 330px}.layout.ticket-mode.details-collapsed{grid-template-columns:245px minmax(390px,1fr) 0}.layout.ticket-mode.details-collapsed .details{display:none}.layout.ticket-mode .home-overview{display:none}.layout.ticket-mode .side .inbox-stats{display:none}.layout.ticket-mode .side .tabs .tab[data-tab="closed"]{display:none}.layout.ticket-mode .side .tabs{padding-top:12px}.layout.ticket-mode #workspace{display:flex!important}.layout.ticket-mode #blank{display:none!important}
.chathead{min-height:64px;display:flex;align-items:center;justify-content:space-between;gap:12px;padding:9px 16px;background:#fff;border-bottom:1px solid var(--hc-border)}.chathead>div:first-child{min-width:0}.chathead strong{font-size:13px}.chathead .muted{margin-top:3px;color:#7b879a;font-size:10px}.chathead>div:last-child{display:flex;gap:6px}.chathead .back{display:inline-flex}.chatbody{min-height:0;flex:1;display:flex;flex-direction:column;align-items:flex-start;gap:11px;overflow:auto;overscroll-behavior:contain;padding:18px 24px;background:#f5f6fb;scrollbar-gutter:stable}.msg{max-width:min(800px,88%);display:flex;align-items:flex-end;gap:8px}.msg.agent{align-self:flex-end;flex-direction:row-reverse}.msg-avatar{width:27px;height:27px;flex:0 0 27px;display:grid;place-items:center;border-radius:50%;background:#e8ebf2;color:#60708b;font-size:10px;font-weight:800}.msg-content{max-width:100%;min-width:90px;padding:10px 13px;border:1px solid #e2e6ee;border-radius:8px;background:#fff;color:#283750;font-size:11px;line-height:1.6;overflow-wrap:anywhere}.msg.agent .msg-content{border-color:#dedcff;background:#efeeff}.hc-message-delivery-uncertain{opacity:.82}.hc-message-delivery-uncertain .msg-content{border-style:dashed;border-color:#d6a34d}.msg.ai .msg-content{border-color:#e0def4;background:#f0effb}.msg.note .msg-content{border-color:#f1dda5;background:#fff6df}.initial-concern .msg-content{border-left:3px solid #d59b35;background:#fffdf7}.compose{position:relative;background:#fff;border-top:1px solid #e2e7ef;padding:9px 14px 12px}.compose textarea{width:100%;min-height:66px;max-height:135px;padding:10px 12px;border:1px solid #e1e6ef;border-radius:8px;background:#fafbfe;font-size:12px}.compose .actions{display:flex;justify-content:flex-end;gap:8px;margin-top:8px}.compose .actions #send{min-width:125px;min-height:36px}.hc-compose-toolbar,.hc-compose-modes,.hc-compose-actions{display:flex;align-items:center;gap:7px}.assist{display:flex;flex-wrap:wrap;gap:6px;margin:7px 0}.assist .btn{min-height:27px;padding:5px 8px;font-size:9px}.hc-quick-replies{height:29px;border:1px solid var(--hc-border);border-radius:6px;padding:0 8px;font-size:10px}.closed{padding:10px 14px;background:#fff8e8;border-top:1px solid #f1dfb8;color:#946316;font-size:10px}
.details{display:flex;flex-direction:column;background:#fff;border-left:1px solid var(--hc-border)}.details-mobile-head{display:flex;align-items:center;justify-content:space-between;min-height:48px;padding:8px 14px;border-bottom:1px solid #edf0f5;font-size:11px}.hc-context-heading{display:flex;align-items:center;gap:10px;padding:12px 14px;border-bottom:1px solid #edf0f5}.hc-customer-avatar{width:34px;height:34px;display:grid;place-items:center;border-radius:50%;background:var(--hc-primary-soft);color:var(--hc-primary);font-weight:800}.hc-context-customer{display:flex;flex-direction:column;min-width:0}.hc-context-customer strong{font-size:11px}.hc-context-customer small{color:#8591a3;font-size:9px;overflow-wrap:anywhere}.hc-context-content{min-height:0;flex:1;overflow:auto;padding:8px 12px 20px;overscroll-behavior:contain}.hc-right-section{border:1px solid #e6eaf1;border-radius:8px;background:#fff;margin:7px 0;overflow:hidden}.hc-right-section>summary{min-height:39px;display:flex;align-items:center;gap:9px;padding:9px 10px;list-style:none;cursor:pointer;color:#34445c;font-size:10px;font-weight:800}.hc-right-section>summary::-webkit-details-marker{display:none}.hc-right-section>summary>i:first-child{width:15px;color:var(--hc-primary);text-align:center}.hc-right-section>summary>i:last-child{margin-left:auto;color:#9aa5b4;font-size:9px;transition:transform .15s}.hc-right-section[open]>summary>i:last-child{transform:rotate(180deg)}.hc-right-section-body{padding:0 10px 11px;border-top:1px solid #f0f2f6}.detail-title{margin:11px 0 6px;color:#748198;font-size:9px;font-weight:850;text-transform:uppercase;letter-spacing:.06em}.detail-card{padding:9px;border:1px solid #e7ebf1;border-radius:7px;background:#fff;margin:7px 0}.detail-row{display:flex;justify-content:space-between;gap:8px;padding:6px 0;border-bottom:1px solid #f0f2f6;font-size:10px}.detail-row:last-child{border-bottom:0}.detail-row span{color:#8793a5}.detail-row strong{max-width:68%;text-align:right;overflow-wrap:anywhere}.hc-ticket-id{display:flex;justify-content:space-between;padding:8px 0;font-size:10px}.hc-ticket-id span{color:#8793a5}.hc-ticket-controls{display:grid;grid-template-columns:1fr 1fr;gap:8px}.hc-field-label{display:block;margin:7px 0 4px;color:#77879a;font-size:9px;font-weight:800;text-transform:uppercase}.hc-context-input{width:100%;height:32px;border:1px solid #dce4ec;border-radius:6px;background:#fff;padding:0 8px;font-size:10px}.hc-save-context{width:100%;margin-top:8px}.hc-assignment-stack{display:grid;gap:7px}.hc-assignment-owner{font-size:10px;color:#7c8999}.hc-issue-box{font-size:10px;line-height:1.6;white-space:pre-wrap;overflow-wrap:anywhere}.hc-customer-actions{display:flex;gap:6px;margin-top:9px}.hc-customer-actions .btn{flex:1}.hc-sla-card{padding:9px;border:1px solid #e5e8f1;border-radius:7px;background:#f9faff}.hc-sla-card strong{display:block;font-size:11px}.hc-sla-card small{display:block;margin-top:3px;color:#8591a3;font-size:9px}.hc-history-card{width:100%;display:flex;align-items:center;justify-content:space-between;gap:9px;text-align:left;padding:10px;margin:5px 0;border:1px solid #e1e7f0;border-radius:9px;background:linear-gradient(110deg,#fff 0%,#fbfcff 100%);color:inherit;cursor:pointer;box-shadow:0 2px 7px rgba(31,48,91,.035);text-decoration:none;transition:border-color .15s,transform .15s,box-shadow .15s}.hc-history-card:hover{border-color:#bdc9e6;background:#f9faff;transform:translateY(-1px);box-shadow:0 5px 13px rgba(31,48,91,.07)}.hc-history-kind-icon{width:30px;height:30px;flex:0 0 30px;display:grid;place-items:center;border-radius:8px;background:#eef2ff;color:#5868bf;font-size:12px}.hc-history-kind-icon.conversation-kind{background:#eaf5f8;color:#347f91}.hc-history-card-main{min-width:0;flex:1}.hc-history-status{flex:0 0 auto;padding:4px 7px;border-radius:6px;background:#eef2ff;color:#5362ae;font-size:8px;font-style:normal;font-weight:800;white-space:nowrap;text-transform:capitalize}.hc-history-card-main>small i{color:#7b88bd;margin-right:2px}.hc-history-card-main>strong{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;text-overflow:ellipsis;overflow-wrap:anywhere;line-height:1.35}.hc-history-card-main>small{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;text-overflow:ellipsis;overflow-wrap:anywhere;line-height:1.35}.hc-history-card:hover{border-color:#c9c7ff;background:#fafaff}.hc-history-card-main{min-width:0}.hc-history-card-main strong{display:block;font-size:9px}.hc-history-card-main small{display:block;margin-top:3px;color:#8995a5;font-size:8px}.hc-history-card em{font-size:8px;font-style:normal;color:#69758a;white-space:nowrap}.hc-activity-list{border-left:1px solid #d9e2eb;margin:5px 0 5px 5px;padding-left:13px}.hc-activity-item{position:relative;padding:0 0 11px}.hc-activity-item:before{content:"";position:absolute;left:-18px;top:3px;width:7px;height:7px;border-radius:50%;background:#625cf5;border:2px solid #fff;box-shadow:0 0 0 1px #d7d8fa}.hc-activity-item strong{display:block;font-size:9px}.hc-activity-item small{color:#8a96a5;font-size:8px}.hc-activity-item p{font-size:9px;color:#637286;margin:3px 0;white-space:pre-wrap}.hc-private-panel-head{display:flex;align-items:center;justify-content:space-between;gap:8px;margin:9px 0}.hc-private-panel-head strong{font-size:10px}.hc-private-panel-intro{color:#8591a3;font-size:9px;line-height:1.5}.hc-private-note{padding:9px;margin:6px 0;border:1px solid #f1dfb3;border-left:3px solid #daa13d;border-radius:6px;background:#fffaf0}.hc-private-note header{display:flex;justify-content:space-between;color:#86601c;font-size:9px}.hc-private-note p{margin:5px 0 0;color:#594b32;font-size:10px;white-space:pre-wrap}.hc-private-empty{padding:12px;border:1px dashed #dce3ea;border-radius:6px;text-align:center;color:#8a96a4;font-size:9px}.hc-note-count{margin-left:auto;padding:2px 6px;border-radius:10px;background:#f0efff;color:#5148e8;font-size:8px}.hc-side-item{width:100%;text-align:left;border:1px solid #e2e8ef;border-radius:6px;background:#fff;padding:8px;margin:0 0 6px;cursor:pointer}.hc-side-item strong{display:block;font-size:9px}.hc-side-item small{display:block;margin-top:3px;font-size:8px;color:#8592a2}.hc-context-content .hc-collapsible{border:0;border-radius:6px}.hc-context-content .hc-collapsible summary{font-size:10px}.summary-side{font-size:10px;line-height:1.55;white-space:pre-wrap;margin-top:8px}
.hc-agent-footer{height:38px;min-height:38px;display:flex;align-items:center;gap:20px;padding:0 18px;background:#fff;border-top:1px solid var(--hc-border);color:#7c899a;font-size:9px;position:relative;z-index:55}.hc-footer-network{display:flex;align-items:center;gap:7px}.hc-footer-network i{width:7px;height:7px;border-radius:50%;background:#a0a9b7}.hc-footer-network.is-good i{background:#0f9f6e}.hc-footer-network.is-unstable i{background:#d59b35}.hc-footer-network.is-offline i{background:#d84c59}.hc-agent-footer #footerSession{margin-left:auto}.hc-connection-warning{position:fixed;top:108px;left:0;right:0;z-index:65;padding:7px 14px;background:#fff7e8;color:#956316;font-size:10px}.layout.details-open .details{transform:translateX(0)}.layout.details-open .details-scrim{display:block;position:fixed;z-index:49;inset:108px 0 38px;background:#17243a44}
.hc-preview-modal,.hc-crm-modal{position:fixed;inset:0;z-index:1000;display:grid;place-items:center;padding:20px;background:#17243a66}.hc-preview-backdrop,.hc-crm-backdrop{position:absolute;inset:0}.hc-preview-dialog,.hc-crm-dialog{position:relative;width:min(640px,100%);max-height:90dvh;overflow:auto;background:#fff;border-radius:10px;padding:18px}.hc-preview-head,.hc-crm-dialog header,.hc-crm-dialog footer{display:flex;align-items:center;justify-content:space-between;gap:10px}.hc-preview-content{max-height:70vh;overflow:auto}.hc-preview-content img,.hc-preview-content video{max-width:100%;max-height:65vh}.hc-crm-dialog textarea,.hc-crm-dialog input,.hc-crm-dialog select{width:100%;padding:9px;border:1px solid var(--hc-border);border-radius:6px}.hc-crm-dialog label{display:block;margin:10px 0 5px;font-size:10px;font-weight:700}.hc-crm-dialog footer{justify-content:flex-end;margin-top:12px}.details-scrim,.inbox-scrim{display:none}#toggleInbox{display:none}
@media(max-width:1120px){.layout.ticket-mode{grid-template-columns:235px minmax(0,1fr)}.details{position:fixed;z-index:70;top:108px;right:0;bottom:38px;width:min(370px,92vw);box-shadow:-12px 0 32px #17243a22;transform:translateX(105%);transition:transform .18s}.layout.details-open .details{transform:translateX(0)}.layout.details-open .details-scrim{display:block;position:fixed;z-index:69;inset:108px 0 38px;background:#17243a44}.layout.home-mode{grid-template-columns:235px minmax(0,1fr)}}
@media(max-width:760px){.top{height:56px;min-height:56px;padding:0 10px;gap:7px}.hc-top-brand>span,.hc-top-nav{display:none}.agent{gap:6px}.agent>span:not(.avatar),.agent .btn:not(.availability-control){display:none}.agent .avatar{width:27px;height:27px}.hc-global-search{height:43px;padding:0 10px}.hc-global-search input{width:100%}.layout,.layout.home-mode,.layout.ticket-mode{height:calc(100dvh - 137px);display:block;position:relative}.side{position:absolute;inset:0;z-index:5;width:100%}.layout.ticket-mode .side{width:100%}.layout.ticket-mode.open .side{display:none}.layout.ticket-mode.inbox-open .side{display:flex!important;position:fixed;top:99px;bottom:38px;left:0;right:auto;width:min(320px,90vw);z-index:75;box-shadow:12px 0 32px #17243a22}.layout.ticket-mode.inbox-open #inboxScrim{display:block;position:fixed;z-index:69;inset:99px 0 38px;background:#17243a44}.layout.ticket-mode .main{display:none}.layout.ticket-mode.open .main{display:flex;position:absolute;inset:0}.layout.home-mode .side{position:absolute;top:0;left:0;right:0;height:94px;width:100%;z-index:5;border-right:0;border-bottom:1px solid var(--hc-border)}.layout.home-mode .side-heading{min-height:46px;padding:6px 12px}.layout.home-mode .side-heading .icon-btn{width:29px;height:29px}.layout.home-mode .tabs{padding:0 10px 7px}.layout.home-mode .tab{min-height:32px}.layout.home-mode .main{display:block;position:absolute;top:94px;left:0;right:0;bottom:0}.layout.home-mode .side .list{display:none}.layout.home-mode .tabs{max-width:360px}.home-overview{padding:12px}.home-welcome{padding:14px;align-items:flex-start}.home-welcome .btn{font-size:0}.home-welcome .btn i{font-size:12px}.home-metrics{grid-template-columns:1fr 1fr;gap:7px;margin:10px 0}.home-metrics article{min-height:80px;padding:10px}.home-metrics article strong{font-size:19px}.home-ticket-list{grid-template-columns:1fr}.chathead{min-height:56px;padding:7px 9px}.chathead #toggleInbox{display:inline-flex!important}.chathead>div:last-child{gap:4px}.chathead .btn{min-height:28px;padding:5px 7px;font-size:9px}.chathead>div:first-child{display:flex;align-items:center;gap:5px;flex-wrap:wrap}.chathead>div:first-child strong{max-width:42vw;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:11px}.chathead>div:first-child .muted{display:none}.chathead .back,.chathead #toggleInbox,.chathead #nextTicket{font-size:0!important;padding:6px 8px!important}.chathead .back i,.chathead #toggleInbox i,.chathead #nextTicket i{font-size:11px!important}.chatbody{padding:12px 8px;gap:9px}.msg{max-width:97%}.msg-content{padding:9px 10px;font-size:11px}.compose{max-height:43dvh;overflow:auto;padding:8px}.compose textarea{min-height:58px;max-height:100px;font-size:16px}.assist{flex-wrap:nowrap;overflow:auto}.assist .btn{flex:0 0 auto}.compose .actions #send{width:100%}.details{top:99px;bottom:38px;width:min(430px,calc(100vw - 12px))}.layout.details-open .details-scrim{inset:99px 0 38px}.hc-agent-footer{height:38px;min-height:38px;padding:0 9px;gap:9px;font-size:8px}.hc-agent-footer #footerSession{margin-left:auto}}
@media(prefers-reduced-motion:reduce){*,*::before,*::after{scroll-behavior:auto!important;transition:none!important}}

/* v135 focused workspace refinement */
.layout.home-mode .home-overview{padding:18px 22px 26px!important}
.layout.home-mode .home-welcome,.layout.home-mode .home-metrics{display:none!important}
.layout.home-mode .home-list-head{margin:0 0 14px!important;padding:2px 0 12px!important;border-bottom:1px solid #e4e9f2!important}
.layout.home-mode .home-list-head h2{font-size:18px!important}
.layout.home-mode .home-ticket-list{display:grid!important;grid-template-columns:minmax(0,1fr)!important;gap:10px!important;max-width:1100px}
.layout.home-mode .home-ticket-card{padding:16px 18px!important;border:1px solid #dfe5ef!important;border-radius:11px!important;box-shadow:0 2px 8px rgba(27,43,71,.035)!important;min-height:104px!important}
.layout.home-mode .home-ticket-card:hover{border-color:#aaa5fa!important;box-shadow:0 7px 18px rgba(47,55,120,.08)!important;transform:translateY(-1px)}
.layout.home-mode .home-ticket-card strong{font-size:13px!important;color:#26364d!important}
.layout.home-mode .home-ticket-card p{font-size:12px!important;line-height:1.6!important;color:#52647c!important;margin:10px 0!important;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.layout.home-mode .home-ticket-card footer{font-size:10px!important;color:#74839a!important}
.layout.home-mode .side .side-heading{padding-bottom:14px!important}.layout.home-mode .side .tabs{display:grid!important;grid-template-columns:1fr!important;gap:7px!important;padding:8px 10px!important}.layout.home-mode .side .tab{justify-content:flex-start!important;padding:10px 12px!important;min-height:42px!important;font-size:11px!important}
.layout.home-mode .side .inbox-stats{display:none!important}.layout.home-mode .side .list{display:none!important}
/* Readable conversation and a compact, floating-style (but in-flow) reply surface. */
.layout.ticket-mode .chatbody{flex:1 1 auto!important;min-height:0!important;overflow-y:auto!important;padding:22px clamp(18px,3vw,48px)!important;gap:16px!important;background:#f5f7fb!important}
.layout.ticket-mode .msg{max-width:min(760px,84%)!important;align-items:flex-start!important;gap:10px!important}
.layout.ticket-mode .msg-content{padding:13px 16px!important;border-radius:13px!important;font-size:13px!important;line-height:1.65!important;overflow-wrap:anywhere!important;box-shadow:0 3px 10px rgba(26,43,71,.055)!important}
.layout.ticket-mode .msg.visitor .msg-content{border-top-left-radius:4px!important;background:#fff!important;border:1px solid #e0e7f0!important}
.layout.ticket-mode .msg.agent .msg-content{border-top-right-radius:4px!important;background:#e9efff!important;border:1px solid #d7e1ff!important;color:#243b66!important}
.layout.ticket-mode .msg.ai .msg-content{background:#f1efff!important;border:1px solid #e0dcff!important}
.layout.ticket-mode .compose{flex:0 0 auto!important;margin:0 18px 14px!important;padding:12px 14px 10px!important;border:1px solid #dfe6f1!important;border-radius:15px!important;background:#fff!important;box-shadow:0 8px 24px rgba(26,43,71,.09)!important}
.hc-compose-toolbar-legacy,.hc-send-compat{display:none!important}
.layout.ticket-mode .compose textarea{display:block!important;width:100%!important;min-height:78px!important;max-height:180px!important;padding:13px 14px!important;border:1px solid #e1e7f0!important;border-radius:11px!important;background:#fbfcff!important;font-size:13px!important;line-height:1.55!important;resize:vertical!important}
.layout.ticket-mode .assist{display:flex!important;align-items:center!important;gap:7px!important;margin-top:9px!important;overflow:visible!important}
.layout.ticket-mode .assist .btn{width:34px!important;height:32px!important;min-width:34px!important;padding:0!important;display:inline-grid!important;place-items:center!important;border:1px solid #e3e8f1!important;border-radius:9px!important;background:#fff!important;color:#62718a!important;font-size:13px!important;position:relative!important}
.layout.ticket-mode .assist .btn:hover{color:#5148e8!important;border-color:#c9c5ff!important;background:#f8f7ff!important}
.layout.ticket-mode .assist .btn::after{content:attr(title);position:absolute;left:50%;bottom:calc(100% + 9px);transform:translate(-50%,4px);opacity:0;pointer-events:none;white-space:nowrap;padding:6px 9px;border-radius:6px;background:#202b42;color:#fff;font-size:10px;font-weight:650;box-shadow:0 5px 14px #17243a30;transition:.15s ease;z-index:20}
.layout.ticket-mode .assist .btn:hover::after,.layout.ticket-mode .assist .btn:focus-visible::after{opacity:1;transform:translate(-50%,0)}
.hc-followup-top[hidden]{display:none!important}.hc-followup-top{display:inline-flex!important;align-items:center;gap:8px!important;background:#5148e8!important;color:#fff!important;border-color:#5148e8!important;border-radius:9px!important;font-weight:750!important}
.hc-context-icons{position:sticky;top:0;z-index:4;display:flex;align-items:center;justify-content:space-around;gap:5px;padding:8px 10px;background:#fff;border-bottom:1px solid #e6ebf2}
.hc-context-icon{position:relative;display:grid;place-items:center;width:39px;height:36px;border:1px solid transparent;border-radius:9px;background:#fff;color:#74829a;cursor:pointer;font-size:14px}
.hc-context-icon:hover,.hc-context-icon.active{background:#f0efff;border-color:#dedbff;color:#5148e8}
.hc-context-icon::after{content:attr(data-tooltip);position:absolute;left:50%;top:calc(100% + 8px);transform:translate(-50%,-3px);opacity:0;pointer-events:none;white-space:nowrap;padding:6px 9px;border-radius:6px;background:#202b42;color:#fff;font-size:10px;font-weight:650;box-shadow:0 5px 14px #17243a30;transition:.15s ease;z-index:20}
.hc-context-icon:hover::after,.hc-context-icon:focus-visible::after{opacity:1;transform:translate(-50%,0)}
.hc-context-content .hc-right-section[hidden]{display:none!important}
.hc-context-content .hc-right-section{margin:7px 0!important}
.hc-context-content .hc-right-section>summary{display:none!important}
.hc-context-content .hc-right-section-body{padding:12px!important;border-top:0!important}
.hc-context-content #contextPaneCustomer .hc-right-section-body:before{content:'CUSTOMER INFORMATION';display:block;margin:0 0 8px;color:#7a879a;font-size:9px;font-weight:850;letter-spacing:.07em}
.hc-context-content #contextPaneDetails .hc-right-section-body:before{content:'TICKET OVERVIEW & BRIEF';display:block;margin:0 0 8px;color:#7a879a;font-size:9px;font-weight:850;letter-spacing:.07em}
#saveTicketMeta{display:none!important}
@media(max-width:760px){.layout.home-mode .home-overview{padding:12px!important}.layout.home-mode .home-ticket-card{padding:13px!important}.layout.ticket-mode .compose{margin:0 8px 8px!important;padding:9px!important}.layout.ticket-mode .chatbody{padding:12px 9px!important}.layout.ticket-mode .msg{max-width:96%!important}.hc-followup-top span{display:none}.hc-context-icon{width:34px;height:34px}}


.hc-ai-summary-message .msg-content{background:#fff9df!important;border:1px solid #f1df9b!important;color:#594b1d!important;box-shadow:0 3px 12px rgba(148,115,28,.08)!important}.hc-ai-summary-message .msg-text{line-height:1.65!important}.hc-ai-summary-message .msg-text h1,.hc-ai-summary-message .msg-text h2,.hc-ai-summary-message .msg-text h3{margin:8px 0 5px!important;font-size:12px!important}.hc-ai-summary-message .msg-text ul,.hc-ai-summary-message .msg-text ol{padding-left:18px!important;margin:5px 0!important}.hc-ai-summary-message .msg-text p{margin:5px 0!important}.ticket .hc-ticket-list-heading>strong,.ticket .hc-ticket-preview,.home-ticket-card .hc-ticket-card-heading>strong,.home-ticket-card>p{display:-webkit-box!important;-webkit-box-orient:vertical!important;-webkit-line-clamp:2!important;overflow:hidden!important;text-overflow:ellipsis!important;overflow-wrap:anywhere!important;word-break:break-word!important;white-space:normal!important;min-width:0!important}

.hc-assignment-picker{position:relative;min-width:0}.hc-assignment-picker-toggle{width:100%;min-height:39px;display:flex;align-items:center;justify-content:space-between;gap:10px;padding:9px 11px;border:1px solid #dce3ee;border-radius:9px;background:#fff;color:#33445a;font-size:11px;font-weight:650;text-align:left;cursor:pointer}.hc-assignment-picker-toggle:hover,.hc-assignment-picker-toggle[aria-expanded=true]{border-color:#8290d5;box-shadow:0 0 0 3px rgba(102,117,198,.09)}.hc-assignment-picker-panel{position:absolute;z-index:40;top:calc(100% + 5px);left:0;right:0;padding:8px;border:1px solid #dce3ee;border-radius:10px;background:#fff;box-shadow:0 14px 35px rgba(28,43,75,.16)}.hc-assignment-picker-panel[hidden]{display:none!important}.hc-assignment-agent-options{max-height:220px;overflow:auto;margin-top:6px}.hc-assignment-agent-option{width:100%;display:flex;align-items:center;justify-content:space-between;gap:8px;padding:9px;border:0;border-radius:7px;background:#fff;color:#40516a;text-align:left;font-size:10px;cursor:pointer}.hc-assignment-agent-option:hover{background:#f2f4ff}.hc-assignment-agent-option:disabled{opacity:.48;cursor:not-allowed}.hc-assignment-agent-option i{opacity:0;color:#5668bd}.hc-assignment-agent-option[aria-selected=true] i{opacity:1}.hc-assignment-empty{padding:12px;color:#8591a3;font-size:10px;text-align:center}
</style>
<style id="hc-agent-v141-modern-fixes">
.hc-live-support-info-card[hidden]{display:none!important}.hc-live-support-info-card{display:flex;gap:11px;align-items:flex-start;margin:12px 12px 14px;padding:13px;border:1px solid #dbe6f2;border-radius:13px;background:linear-gradient(135deg,#f3f8ff 0%,#f8f7ff 100%);box-shadow:0 5px 16px rgba(37,78,125,.055)}
.hc-live-support-info-icon{width:34px;height:34px;flex:0 0 34px;display:grid;place-items:center;border-radius:10px;background:#e4efff;color:#286ca8;font-size:14px}
.hc-live-support-info-copy{min-width:0;flex:1}.hc-live-support-info-title{display:flex;align-items:center;justify-content:space-between;gap:8px}.hc-live-support-info-title strong{font-size:11px;color:#263e59;font-weight:800}.hc-live-support-info-title span{display:inline-flex;align-items:center;gap:5px;padding:4px 7px;border-radius:20px;background:#e7f7ef;color:#168253;font-size:8px;font-weight:800;white-space:nowrap}.hc-live-support-info-title span i{font-size:6px}.hc-live-support-info-copy p{margin:6px 0 0;color:#64758a;font-size:9px;line-height:1.55}
.hc-modern-loader{width:min(390px,calc(100% - 28px));min-height:190px;margin:18px auto;padding:22px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:9px;border:1px solid #e2e9f3;border-radius:16px;background:linear-gradient(145deg,#fff,#f8faff);box-shadow:0 12px 34px rgba(35,57,93,.07);text-align:center;color:#2b3e58}
.hc-modern-loader strong{font-size:12px;font-weight:800;letter-spacing:.01em}.hc-modern-loader small{font-size:10px;line-height:1.5;color:#8190a5}
.hc-loader-orb{position:relative;width:42px;height:42px;display:block;margin-bottom:2px;border-radius:14px;background:linear-gradient(135deg,#e9efff,#e8e6ff);box-shadow:inset 0 0 0 1px #dce4ff;animation:hcLoaderFloat 1.8s ease-in-out infinite}
.hc-loader-orb i{position:absolute;width:6px;height:6px;border-radius:50%;background:#5e70df;animation:hcLoaderDot 1s ease-in-out infinite}.hc-loader-orb i:nth-child(1){left:10px;top:18px}.hc-loader-orb i:nth-child(2){left:18px;top:18px;animation-delay:.13s}.hc-loader-orb i:nth-child(3){left:26px;top:18px;animation-delay:.26s}
.hc-loader-track{width:150px;height:4px;overflow:hidden;border-radius:9px;background:#e9edf6;margin-top:5px}.hc-loader-track i{display:block;width:42%;height:100%;border-radius:9px;background:linear-gradient(90deg,#6b79e8,#54b7d5);animation:hcLoaderProgress 1.35s ease-in-out infinite}
.hc-loader-skeleton{width:min(300px,100%);display:grid;gap:7px;margin-top:7px}.hc-loader-skeleton i{display:block;height:8px;border-radius:8px;background:linear-gradient(90deg,#edf1f7 20%,#f8faff 45%,#e9eef8 70%);background-size:220% 100%;animation:hcLoaderShimmer 1.25s linear infinite}.hc-loader-skeleton i:nth-child(1){width:92%}.hc-loader-skeleton i:nth-child(2){width:70%}.hc-loader-skeleton i:nth-child(3){width:84%}
.hc-ticket-loader{min-height:230px}.hc-ticket-loader .hc-loader-orb{width:46px;height:46px;border-radius:16px}
@keyframes hcLoaderFloat{0%,100%{transform:translateY(0) rotate(-3deg)}50%{transform:translateY(-4px) rotate(3deg)}}@keyframes hcLoaderDot{0%,80%,100%{transform:translateY(0);opacity:.45}40%{transform:translateY(-6px);opacity:1}}@keyframes hcLoaderProgress{0%{transform:translateX(-110%)}100%{transform:translateX(250%)}}@keyframes hcLoaderShimmer{to{background-position:-220% 0}}
@media(max-width:760px){.hc-live-support-info-card{margin:9px;padding:11px}.hc-modern-loader{min-height:160px;padding:18px}}
@media(prefers-reduced-motion:reduce){.hc-loader-orb,.hc-loader-orb i,.hc-loader-track i,.hc-loader-skeleton i{animation:none!important}}
</style>
<style id="hc-agent-messenger-search-alert-fix-v2">
/* Messenger-style conversation: sender identity and timestamp stay outside the message bubble. */
#messages{display:flex!important;flex-direction:column!important;align-items:stretch!important;gap:0!important;min-width:0!important;}
.layout.ticket-mode #messages .msg{display:flex!important;flex-direction:row!important;align-items:flex-start!important;gap:12px!important;width:fit-content!important;max-width:min(86%,800px)!important;margin:0 0 16px!important;padding:0!important;border:0!important;background:transparent!important;box-shadow:none!important;overflow:visible!important;}
.layout.ticket-mode #messages .msg.agent{flex-direction:row-reverse!important;align-self:flex-end!important;margin-left:auto!important;margin-right:0!important;}
.layout.ticket-mode #messages .msg.visitor,
.layout.ticket-mode #messages .msg.ai,
.layout.ticket-mode #messages .msg.note{align-self:flex-start!important;margin-right:auto!important;}
.layout.ticket-mode #messages .msg .msg-avatar{display:grid!important;place-items:center!important;flex:0 0 36px!important;width:36px!important;height:36px!important;min-width:36px!important;margin:0!important;border:0!important;border-radius:50%!important;background:#dce9f8!important;color:#31547d!important;font-size:12px!important;font-weight:750!important;line-height:1!important;overflow:hidden!important;}
.layout.ticket-mode #messages .msg.agent .msg-avatar{background:#f4dddd!important;color:#8c3d3d!important;}
.layout.ticket-mode #messages .msg.ai .msg-avatar{background:#eee9ff!important;color:#6848b4!important;}
.layout.ticket-mode #messages .msg.note .msg-avatar{background:#fff0c7!important;color:#916000!important;}
.layout.ticket-mode #messages .msg .msg-content{display:flex!important;flex:0 1 auto!important;flex-direction:column!important;align-items:flex-start!important;gap:0!important;width:fit-content!important;min-width:0!important;max-width:100%!important;margin:0!important;padding:0!important;border:0!important;border-radius:0!important;background:transparent!important;color:inherit!important;box-shadow:none!important;font-size:13px!important;line-height:1.55!important;overflow:visible!important;}
.layout.ticket-mode #messages .msg.agent .msg-content{align-items:flex-end!important;}
.layout.ticket-mode #messages .msg .who{display:flex!important;align-items:center!important;gap:6px!important;max-width:100%!important;margin:0 0 6px!important;padding:0 4px!important;color:#45546b!important;font-size:12px!important;font-weight:650!important;line-height:1.25!important;letter-spacing:0!important;text-transform:none!important;}
.layout.ticket-mode #messages .msg.agent .who{justify-content:flex-end!important;color:#5c5688!important;}
.layout.ticket-mode #messages .msg .msg-text{display:block!important;width:fit-content!important;max-width:100%!important;min-width:0!important;margin:0!important;padding:10px 14px!important;border:1px solid #e1e6ed!important;border-radius:15px 15px 15px 4px!important;background:#fff!important;color:#222d3d!important;box-shadow:0 1px 2px rgba(20,30,55,.06)!important;font-size:13px!important;line-height:1.55!important;white-space:pre-wrap!important;overflow-wrap:anywhere!important;word-break:break-word!important;}
.layout.ticket-mode #messages .msg.agent .msg-text{align-self:flex-end!important;border-color:#d6e3f7!important;border-radius:15px 15px 4px 15px!important;background:#dceaff!important;color:#1f3555!important;}
.layout.ticket-mode #messages .msg.ai .msg-text{border-color:#ded5fb!important;background:#f3efff!important;color:#40345e!important;}
.layout.ticket-mode #messages .msg.note .msg-text{border-color:#f0dfa9!important;background:#fff7e4!important;color:#594b1d!important;}
.layout.ticket-mode #messages .msg.initial-concern .msg-text{border-left:3px solid #d59b35!important;background:#fffdf7!important;}
.layout.ticket-mode #messages .msg .msg-text p{margin:4px 0!important;}
.layout.ticket-mode #messages .msg .msg-text p:first-child{margin-top:0!important;}
.layout.ticket-mode #messages .msg .msg-text p:last-child{margin-bottom:0!important;}
.layout.ticket-mode #messages .msg .msg-footer{display:flex!important;align-items:center!important;justify-content:flex-start!important;gap:5px!important;margin:6px 0 0!important;padding:0 4px!important;color:#858fa0!important;font-size:10px!important;font-weight:400!important;line-height:1.2!important;}
.layout.ticket-mode #messages .msg.agent .msg-footer{justify-content:flex-end!important;}
.layout.ticket-mode #messages .msg .msg-footer i{font-size:9px!important;color:#9aa4b3!important;}
.layout.ticket-mode #messages .msg .msg-footer time{font-size:10px!important;color:#858fa0!important;font-variant-numeric:tabular-nums!important;white-space:nowrap!important;}
.layout.ticket-mode #messages .msg .msg-attachment{display:block!important;max-width:100%!important;margin:6px 0 0!important;overflow:hidden!important;}
.layout.ticket-mode #messages .msg .msg-attachment img,
.layout.ticket-mode #messages .msg .msg-attachment video,
.layout.ticket-mode #messages .msg .msg-attachment iframe{display:block!important;max-width:100%!important;border-radius:10px!important;}
.layout.ticket-mode #messages .msg .msg-audit,
.layout.ticket-mode #messages .msg .hc-thread-note-actions{margin-top:6px!important;}
.layout.ticket-mode #messages .msg.is-grouped{margin-top:-12px!important;margin-bottom:4px!important;}
.layout.ticket-mode #messages .msg.is-grouped .msg-avatar,
.layout.ticket-mode #messages .msg.is-grouped .who{visibility:hidden!important;}
.layout.ticket-mode #messages .msg.is-grouped .msg-text{border-top-left-radius:8px!important;}
.layout.ticket-mode #messages .msg.agent.is-grouped .msg-text{border-top-right-radius:8px!important;border-top-left-radius:15px!important;}
.layout.ticket-mode #messages .msg.system{display:flex!important;align-self:center!important;max-width:95%!important;margin:12px auto!important;}
.layout.ticket-mode #messages .msg.system .msg-avatar{display:none!important;}
.layout.ticket-mode #messages .msg.system .msg-content{display:block!important;width:auto!important;padding:0!important;border:0!important;border-radius:0!important;background:transparent!important;box-shadow:none!important;}
.layout.ticket-mode #messages .msg.system .who,
.layout.ticket-mode #messages .msg.system .msg-footer{display:none!important;}
.layout.ticket-mode #messages .msg.system .msg-text{width:fit-content!important;padding:7px 11px!important;border:1px solid #e0e6ef!important;border-radius:999px!important;background:#edf1f7!important;color:#66748a!important;box-shadow:none!important;font-size:10px!important;text-align:center!important;}
/* Notification bell control and its anchored preferences panel. */
.hc-agent-alert-control{position:relative!important;display:inline-flex!important;align-items:center!important;justify-content:center!important;flex:0 0 auto!important;margin:0 2px!important;z-index:45!important;}
#hcAgentAlertToggle{position:relative!important;display:grid!important;place-items:center!important;width:38px!important;height:38px!important;min-width:38px!important;padding:0!important;border:1px solid #42617d!important;border-radius:11px!important;background:#233d58!important;color:#f4f8fc!important;font-size:15px!important;line-height:1!important;box-shadow:0 2px 7px rgba(7,20,35,.12)!important;cursor:pointer!important;transition:background .15s,border-color .15s,transform .15s!important;}
#hcAgentAlertToggle:hover,#hcAgentAlertToggle[aria-expanded="true"]{border-color:#88a8c4!important;background:#315473!important;color:#fff!important;transform:translateY(-1px)!important;}
#hcAgentAlertToggle:focus-visible{outline:3px solid rgba(119,174,224,.5)!important;outline-offset:2px!important;}
#hcAgentAlertToggle>i{display:block!important;font-size:15px!important;}
#hcAgentAlertToggle .hc-alert-visually-hidden{position:absolute!important;width:1px!important;height:1px!important;padding:0!important;margin:-1px!important;overflow:hidden!important;clip:rect(0,0,0,0)!important;white-space:nowrap!important;border:0!important;}
.top .agent .hc-alerts-moved-to-header{display:inline-flex!important;align-items:center!important;justify-content:center!important;gap:6px!important;min-width:38px!important;min-height:38px!important;padding:0 10px!important;border:1px solid #42617d!important;border-radius:11px!important;background:#233d58!important;color:#f4f8fc!important;font-size:11px!important;font-weight:750!important;line-height:1!important;text-decoration:none!important;box-shadow:0 2px 7px rgba(7,20,35,.12)!important;cursor:pointer!important;transition:background .15s,border-color .15s,transform .15s!important;}
.top .agent .hc-alerts-moved-to-header:hover,.top .agent .hc-alerts-moved-to-header:focus-visible{border-color:#88a8c4!important;background:#315473!important;color:#fff!important;transform:translateY(-1px)!important;outline-offset:2px!important;}
#hcAgentAlertSettings .hc-alert-volume{display:grid!important;grid-template-columns:minmax(65px,1fr) minmax(90px,1.3fr) 38px!important;align-items:center!important;gap:9px!important;margin:13px 0!important;}
#hcAgentAlertSettings .hc-alert-volume input[type=range]{width:100%!important;min-width:0!important;}
#hcAgentAlertSettings{position:absolute!important;top:calc(100% + 9px)!important;right:0!important;left:auto!important;z-index:100000!important;width:min(330px,calc(100vw - 22px))!important;max-height:min(75vh,520px)!important;overflow:auto!important;padding:16px!important;border:1px solid #dfe6ef!important;border-radius:14px!important;background:#fff!important;box-shadow:0 18px 48px rgba(13,29,49,.24)!important;color:#25364b!important;}
#hcAgentAlertSettings[hidden]{display:none!important;}
#hcAgentAlertSettings>strong{font-size:13px!important;font-weight:800!important;color:#24364c!important;}
#hcAgentAlertSettings #hcAgentAlertStatus{font-size:11px!important;line-height:1.5!important;color:#69788d!important;}
#hcAgentAlertSettings label{color:#41536b!important;}
#hcAgentAlertSettings input[type="checkbox"]{width:16px!important;height:16px!important;accent-color:#4269a6!important;}
#hcAgentAlertSettings input[type="range"]{accent-color:#526bc1!important;}
#hcAgentAlertSettings .hc-alert-actions{display:flex!important;gap:7px!important;flex-wrap:wrap!important;margin-top:12px!important;}
#hcAgentAlertSettings .hc-alert-actions button{min-height:34px!important;padding:8px 10px!important;border:1px solid #dce4ef!important;border-radius:8px!important;background:#f7f9fc!important;color:#43536a!important;font-size:10px!important;font-weight:700!important;}
#hcAgentAlertSettings .hc-alert-actions button.primary{border-color:#3f5da2!important;background:#3f5da2!important;color:#fff!important;}
#hcAgentAlertSettings .hc-alert-actions button:focus-visible{outline:2px solid #8298df!important;outline-offset:2px!important;}
/* A true separate results screen, independent of the inbox's quick queue filter. */
.layout.hc-search-mode{grid-template-columns:minmax(0,1fr)!important;}
.layout.hc-search-mode .side{display:none!important;}
.layout.hc-search-mode .main{display:flex!important;position:relative!important;inset:auto!important;grid-column:1/-1!important;grid-row:1!important;width:100%!important;height:100%!important;min-width:0!important;min-height:0!important;overflow:hidden!important;}
.layout.hc-search-mode .hc-global-search-page:not([hidden]){display:block!important;flex:1 1 auto!important;width:100%!important;min-width:0!important;height:100%!important;max-height:100%!important;overflow-y:auto!important;overscroll-behavior:contain!important;background:#f5f7fb!important;}
.layout.hc-search-mode .details{display:none!important;}
.hc-global-search-page-head{align-items:center!important;padding-bottom:15px!important;border-bottom:1px solid #e5eaf2!important;}
.hc-global-search-page-head .btn{display:inline-flex!important;align-items:center!important;gap:7px!important;min-height:36px!important;padding:8px 12px!important;border:1px solid #dce4ef!important;border-radius:9px!important;background:#fff!important;color:#4c5d75!important;font-size:11px!important;font-weight:700!important;}
.hc-global-search-page-head .btn:hover{border-color:#c7c8f1!important;background:#f8f7ff!important;color:#5148bd!important;}
.hc-search-results{padding-bottom:20px!important;}
.hc-search-card{min-height:112px!important;}
@media(max-width:760px){
 .layout.hc-search-mode{display:block!important;position:relative!important;height:calc(100dvh - 137px)!important;min-height:0!important;overflow:hidden!important;}
 .layout.hc-search-mode .main{display:flex!important;position:absolute!important;inset:0!important;top:0!important;right:0!important;bottom:0!important;left:0!important;width:100%!important;height:100%!important;min-height:0!important;overflow:hidden!important;}
 .layout.hc-search-mode .hc-global-search-page:not([hidden]){height:100%!important;padding:14px 12px!important;}
 .layout.hc-search-mode .hc-global-search-page-head{flex-direction:column!important;align-items:stretch!important;gap:10px!important;margin-bottom:13px!important;}
 .layout.hc-search-mode .hc-global-search-page-head h1{font-size:20px!important;}
 .layout.hc-search-mode .hc-global-search-page-head .btn{align-self:flex-start!important;}
 .layout.hc-search-mode .hc-search-results{grid-template-columns:minmax(0,1fr)!important;gap:9px!important;}
 .layout.hc-search-mode .hc-search-card{min-height:0!important;padding:12px!important;}
 .hc-agent-alert-control{position:relative!important;}
 #hcAgentAlertSettings{top:calc(100% + 8px)!important;right:-5px!important;width:min(320px,calc(100vw - 18px))!important;}
}

/* Unified support search v2 — independent page state, not an inbox/ticket overlay. */
#layout.hc-search-mode{display:grid!important;grid-template-columns:minmax(0,1fr)!important;grid-template-rows:minmax(0,1fr)!important;position:relative!important;width:100%!important;height:calc(100dvh - 98px)!important;min-height:0!important;max-height:none!important;overflow:hidden!important;background:#f5f7fb!important;}
#layout.hc-search-mode>.side,
#layout.hc-search-mode>.details,
#layout.hc-search-mode>.details-scrim,
#layout.hc-search-mode>.inbox-scrim{display:none!important;}
#layout.hc-search-mode>.main{display:flex!important;position:relative!important;inset:auto!important;grid-column:1!important;grid-row:1!important;width:100%!important;height:100%!important;min-width:0!important;min-height:0!important;max-height:none!important;overflow:hidden!important;background:#f5f7fb!important;}
#layout.hc-search-mode>.main>#hcSearchResultsPage{display:flex!important;flex:1 1 auto!important;flex-direction:column!important;align-items:stretch!important;width:100%!important;height:100%!important;min-width:0!important;min-height:0!important;max-height:none!important;overflow-y:auto!important;overflow-x:hidden!important;overscroll-behavior:contain!important;padding:clamp(18px,3vw,38px)!important;background:#f5f7fb!important;}
#layout.hc-search-mode>.main>#hcSearchResultsPage[hidden]{display:none!important;}
#layout.hc-search-mode>.main>#homeOverview,
#layout.hc-search-mode>.main>#blank,
#layout.hc-search-mode>.main>#workspace{display:none!important;visibility:hidden!important;}
body.hc-agent-search-open>.hc-global-search{display:none!important;}
body.hc-agent-search-open>.details,
body.hc-agent-search-open>.details-scrim,
body.hc-agent-search-open>.inbox-scrim{display:none!important;}
.hc-global-search{margin:0!important;min-width:0!important;}
.hc-global-search #ticketSearch{flex:1 1 auto!important;width:auto!important;min-width:0!important;height:36px!important;padding:0 12px!important;border:1px solid #dce3ee!important;border-radius:9px!important;background:#f9faff!important;color:#25344b!important;font-size:12px!important;}
.hc-global-search #ticketSearch:focus{outline:0!important;border-color:#8a8af2!important;box-shadow:0 0 0 3px rgba(98,92,245,.12)!important;}
.hc-global-search #globalSearchSubmit{display:inline-flex!important;align-items:center!important;justify-content:center!important;gap:8px!important;min-width:94px!important;min-height:36px!important;padding:0 14px!important;border:1px solid #5148e8!important;border-radius:9px!important;background:#5148e8!important;color:#fff!important;font-size:11px!important;font-weight:750!important;cursor:pointer!important;}
.hc-global-search #globalSearchSubmit:hover{background:#4038ca!important;border-color:#4038ca!important;color:#fff!important;}
.hc-global-search #globalSearchSubmit:disabled{opacity:.65!important;cursor:wait!important;}
.hc-global-search-page-head{display:flex!important;align-items:center!important;justify-content:space-between!important;gap:16px!important;margin:0 0 18px!important;padding:0 0 17px!important;border-bottom:1px solid #e4e9f2!important;}
.hc-global-search-page-head h1{margin:5px 0 4px!important;color:#1e2c43!important;font-size:clamp(21px,2vw,27px)!important;font-weight:800!important;line-height:1.2!important;letter-spacing:-.025em!important;}
.hc-global-search-page-head p{margin:0!important;color:#738198!important;font-size:11px!important;line-height:1.55!important;}
.hc-global-search-page-head>.btn{display:inline-flex!important;align-items:center!important;justify-content:center!important;gap:8px!important;min-height:37px!important;padding:8px 12px!important;border:1px solid #dce3ed!important;border-radius:9px!important;background:#fff!important;color:#4d5d74!important;font-size:11px!important;font-weight:700!important;white-space:nowrap!important;}
.hc-global-search-page-head>.btn:hover{border-color:#bbb9f5!important;background:#f8f7ff!important;color:#4e46c6!important;}
.hc-search-page-form{display:grid!important;gap:8px!important;width:100%!important;max-width:900px!important;margin:0 0 18px!important;padding:16px!important;border:1px solid #e5eaf2!important;border-radius:13px!important;background:#fff!important;box-shadow:0 3px 14px rgba(25,40,67,.035)!important;}
.hc-search-page-form>label{display:block!important;margin:0!important;color:#53627a!important;font-size:10px!important;font-weight:800!important;letter-spacing:.04em!important;}
.hc-search-page-input-wrap{display:flex!important;align-items:center!important;gap:9px!important;min-width:0!important;min-height:43px!important;padding:4px 5px 4px 12px!important;border:1px solid #dfe5ef!important;border-radius:10px!important;background:#f9faff!important;}
.hc-search-page-input-wrap>i{flex:0 0 auto!important;color:#8793aa!important;font-size:13px!important;}
.hc-search-page-input-wrap input{display:block!important;flex:1 1 auto!important;width:100%!important;min-width:0!important;height:34px!important;padding:0 5px!important;border:0!important;outline:0!important;background:transparent!important;box-shadow:none!important;color:#25344b!important;font-size:12px!important;}
.hc-search-page-input-wrap input:focus{border:0!important;outline:0!important;box-shadow:none!important;}
.hc-search-page-input-wrap button{display:inline-flex!important;align-items:center!important;justify-content:center!important;gap:7px!important;flex:0 0 auto!important;min-width:92px!important;min-height:34px!important;padding:0 13px!important;border:1px solid #5148e8!important;border-radius:8px!important;background:#5148e8!important;color:#fff!important;font-size:10px!important;font-weight:800!important;cursor:pointer!important;}
.hc-search-page-input-wrap button:hover{background:#4038ca!important;border-color:#4038ca!important;color:#fff!important;}
.hc-search-page-input-wrap button:disabled{opacity:.6!important;cursor:wait!important;}
.hc-search-counts{display:flex!important;flex-wrap:wrap!important;gap:8px!important;margin:0 0 14px!important;}
.hc-search-counts span{display:inline-flex!important;align-items:center!important;gap:7px!important;min-height:29px!important;padding:6px 10px!important;border:1px solid #e2e8f1!important;border-radius:999px!important;background:#fff!important;color:#5e6c82!important;font-size:10px!important;font-weight:750!important;}
.hc-search-results{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;align-content:start!important;gap:11px!important;width:100%!important;padding:0 0 24px!important;}
.hc-search-card,button.hc-search-card{display:flex!important;align-items:flex-start!important;gap:12px!important;width:100%!important;min-width:0!important;min-height:104px!important;margin:0!important;padding:14px!important;border:1px solid #e1e7f0!important;border-radius:12px!important;background:#fff!important;color:#2f3e55!important;text-align:left!important;text-decoration:none!important;font:inherit!important;box-shadow:0 2px 9px rgba(25,40,67,.035)!important;cursor:pointer!important;}
.hc-search-card:hover{transform:translateY(-1px)!important;border-color:#cdd5e8!important;box-shadow:0 7px 18px rgba(25,40,67,.075)!important;}
.hc-search-card:focus-visible{outline:2px solid #8582ef!important;outline-offset:2px!important;}
.hc-search-card-icon{display:grid!important;place-items:center!important;flex:0 0 36px!important;width:36px!important;height:36px!important;border-radius:10px!important;background:#edf2ff!important;color:#5269b0!important;font-size:14px!important;}
.hc-search-card-main{display:block!important;flex:1 1 auto!important;min-width:0!important;}
.hc-search-card-main>header{display:flex!important;align-items:flex-start!important;justify-content:space-between!important;gap:8px!important;}
.hc-search-card-main>header>strong{display:block!important;min-width:0!important;color:#293852!important;font-size:12px!important;font-weight:800!important;line-height:1.4!important;overflow-wrap:anywhere!important;}
.hc-search-card-main>p{margin:6px 0!important;color:#66748a!important;font-size:10px!important;line-height:1.55!important;overflow-wrap:anywhere!important;}
.hc-search-card-main>small{display:block!important;margin-top:3px!important;color:#8793a5!important;font-size:9px!important;line-height:1.5!important;overflow-wrap:anywhere!important;}
.hc-search-card-main>.hc-search-relationship{margin-top:7px!important;padding:6px 8px!important;border-radius:7px!important;background:#f5f7fc!important;color:#5b6680!important;font-weight:700!important;}
.hc-search-kind{display:inline-flex!important;flex:0 0 auto!important;padding:4px 6px!important;border-radius:6px!important;background:#edf1f7!important;color:#66748a!important;font-size:8px!important;font-style:normal!important;font-weight:850!important;text-transform:uppercase!important;}
.hc-search-card--hck{border-color:#d8ece3!important;background:#fff!important;}
.hc-search-card--hck .hc-search-card-icon{background:#e4f6ed!important;color:#21835e!important;}
.hc-search-card--followup{border-color:#f0e1c2!important;background:#fff!important;}
.hc-search-card--followup .hc-search-card-icon{background:#fff1d8!important;color:#9a6c22!important;}
.hc-search-empty{grid-column:1/-1!important;display:grid!important;justify-items:center!important;gap:8px!important;min-height:180px!important;padding:38px 20px!important;border:1px dashed #d9e1ec!important;border-radius:13px!important;background:#fff!important;color:#77859a!important;text-align:center!important;}
.hc-search-empty>i{color:#7772dc!important;font-size:24px!important;}
.hc-search-empty>strong{color:#34445d!important;font-size:13px!important;font-weight:800!important;}
.hc-search-empty>span{color:#7f8ba0!important;font-size:10px!important;line-height:1.5!important;}
@media(max-width:760px){
 #layout.hc-search-mode{display:block!important;height:calc(100dvh - 94px)!important;min-height:0!important;}
 #layout.hc-search-mode>.main{display:flex!important;position:absolute!important;inset:0!important;width:100%!important;height:100%!important;min-height:0!important;overflow:hidden!important;}
 #layout.hc-search-mode>.main>#hcSearchResultsPage{padding:15px 12px 20px!important;}
 .hc-global-search-page-head{align-items:flex-start!important;flex-direction:column!important;gap:12px!important;margin-bottom:13px!important;padding-bottom:13px!important;}
 .hc-global-search-page-head>.btn{align-self:flex-start!important;}
 .hc-search-page-form{padding:12px!important;margin-bottom:13px!important;}
 .hc-search-page-input-wrap{gap:6px!important;padding-left:9px!important;}
 .hc-search-page-input-wrap button{min-width:76px!important;padding:0 9px!important;}
 .hc-search-page-input-wrap button span{display:inline!important;}
 .hc-search-results{grid-template-columns:minmax(0,1fr)!important;gap:8px!important;}
 .hc-search-card,button.hc-search-card{min-height:0!important;padding:11px!important;}
}

</style>

<style id="hc-agent-followup-mobile-layout-v153">
/* v153: correct the actual HelpCenter Agent Workspace responsive layout.
   The follow-up ticket is rendered here, not in the standalone HCK admin shell. */
@media (max-width:1120px), (max-device-width:600px) {
  html,body{width:100%!important;max-width:100%!important;overflow:hidden!important}
  .top{height:56px!important;min-height:56px!important;padding:0 10px!important;gap:7px!important}
  .hc-top-brand>span,.hc-top-nav{display:none!important}
  .agent{gap:6px!important}
  .agent>span:not(.avatar),.agent .btn:not(.availability-control){display:none!important}
  .agent .avatar{width:28px!important;height:28px!important}
  .hc-global-search{height:43px!important;min-height:43px!important;padding:0 10px!important;gap:8px!important}
  .hc-global-search input{width:100%!important;min-width:0!important;flex:1 1 auto!important}
  .layout.ticket-mode{display:block!important;position:relative!important;width:100%!important;max-width:100%!important;height:calc(100dvh - 137px)!important;min-height:0!important;grid-template-columns:minmax(0,1fr)!important;overflow:hidden!important}
  .layout.ticket-mode .side{position:absolute!important;inset:0!important;z-index:5!important;width:100%!important;min-width:0!important;display:flex!important}
  .layout.ticket-mode.open .side{display:none!important}
  .layout.ticket-mode .main{display:none!important;position:absolute!important;inset:0!important;width:100%!important;min-width:0!important;height:100%!important}
  .layout.ticket-mode.open .main{display:flex!important;grid-column:1!important}
  .layout.ticket-mode.inbox-open .side{display:flex!important;position:fixed!important;top:99px!important;bottom:38px!important;left:0!important;right:auto!important;width:min(320px,90vw)!important;z-index:75!important;box-shadow:12px 0 32px rgba(23,36,58,.18)!important}
  .layout.ticket-mode.inbox-open #inboxScrim{display:block!important;position:fixed!important;z-index:69!important;inset:99px 0 38px!important;background:rgba(23,36,58,.35)!important}
  .layout.ticket-mode .chathead{display:flex!important;align-items:center!important;justify-content:space-between!important;gap:8px!important;min-height:56px!important;padding:7px 9px!important;flex-wrap:wrap!important}
  .layout.ticket-mode .chathead>div:first-child{display:flex!important;align-items:center!important;gap:5px!important;min-width:0!important;flex-wrap:wrap!important}
  .layout.ticket-mode .chathead>div:first-child strong{max-width:46vw!important;overflow:hidden!important;text-overflow:ellipsis!important;white-space:nowrap!important;font-size:12px!important}
  .layout.ticket-mode .chathead>div:first-child .muted{display:none!important}
  .layout.ticket-mode .chathead>div:last-child{display:flex!important;align-items:center!important;gap:4px!important;flex-wrap:nowrap!important}
  .layout.ticket-mode .chathead .btn{min-height:32px!important;padding:6px 8px!important;font-size:10px!important}
  .layout.ticket-mode .chathead #toggleInbox{display:inline-flex!important}
  .layout.ticket-mode .chatbody{display:flex!important;flex:1 1 auto!important;min-height:0!important;overflow-y:auto!important;overflow-x:hidden!important;padding:12px 9px!important;gap:12px!important}
  .layout.ticket-mode #messages{min-width:0!important;width:100%!important}
  .layout.ticket-mode #messages .msg{max-width:96%!important;gap:8px!important}
  .layout.ticket-mode #messages .msg .msg-text{font-size:13px!important;line-height:1.6!important;overflow-wrap:anywhere!important}
  .layout.ticket-mode .hc-handoff-banner{display:grid!important;grid-template-columns:34px minmax(0,1fr)!important;align-items:start!important;gap:9px!important;margin:9px!important;padding:12px!important;border-radius:12px!important}
  .layout.ticket-mode .hc-handoff-mark{width:32px!important;height:32px!important;grid-row:1!important}
  .layout.ticket-mode .hc-handoff-copy{min-width:0!important}
  .layout.ticket-mode .hc-handoff-copy .eyebrow{font-size:9px!important;letter-spacing:.09em!important}
  .layout.ticket-mode .hc-handoff-copy strong{font-size:13px!important;line-height:1.4!important;overflow-wrap:anywhere!important}
  .layout.ticket-mode .hc-handoff-copy p{font-size:11px!important;line-height:1.55!important}
  .layout.ticket-mode .hc-handoff-meta{grid-column:1/-1!important;display:flex!important;flex-wrap:wrap!important;gap:7px 12px!important;font-size:10px!important}
  .layout.ticket-mode .hc-handoff-brief-panel{margin:8px!important;border-radius:12px!important}
  .layout.ticket-mode .hc-handoff-brief-panel>summary{display:flex!important;align-items:flex-start!important;gap:7px!important;flex-wrap:wrap!important;padding:11px!important}
  .layout.ticket-mode .hc-handoff-brief-panel>summary>span{font-size:12px!important}
  .layout.ticket-mode .hc-handoff-brief-panel>summary>small{margin-left:0!important;font-size:9px!important}
  .layout.ticket-mode .hc-handoff-card{padding:12px!important;gap:11px!important}
  .layout.ticket-mode .hc-handoff-card-head{align-items:flex-start!important;flex-wrap:wrap!important}
  .layout.ticket-mode .hc-handoff-card-head strong{font-size:13px!important}
  .layout.ticket-mode .hc-handoff-card-head small{font-size:10px!important}
  .layout.ticket-mode .hc-handoff-meta-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:7px!important}
  .layout.ticket-mode .hc-handoff-meta-item{min-width:0!important;padding:9px!important}
  .layout.ticket-mode .hc-handoff-meta-item small{font-size:9px!important}
  .layout.ticket-mode .hc-handoff-meta-item strong{font-size:11px!important;line-height:1.45!important;overflow-wrap:anywhere!important}
  .layout.ticket-mode .hc-handoff-section{min-width:0!important;padding:12px!important}
  .layout.ticket-mode .hc-handoff-section h4{font-size:12px!important}
  .layout.ticket-mode .hc-handoff-section p,.layout.ticket-mode .hc-handoff-richtext{font-size:12px!important;line-height:1.65!important}
  .layout.ticket-mode .hc-handoff-grid,.layout.ticket-mode .hc-handoff-analysis-grid{grid-template-columns:minmax(0,1fr)!important}
  .layout.ticket-mode .hc-handoff-stats{grid-template-columns:repeat(3,minmax(0,1fr))!important;gap:6px!important}
  .layout.ticket-mode .hc-handoff-stat{padding:8px 5px!important}
  .layout.ticket-mode .hc-handoff-stat strong{font-size:17px!important}
  .layout.ticket-mode .hc-handoff-stat small{font-size:9px!important}
  .layout.ticket-mode .compose{flex:0 0 auto!important;max-height:43dvh!important;overflow-y:auto!important;margin:0 8px 8px!important;padding:9px!important;border-radius:12px!important}
  .layout.ticket-mode .compose textarea{min-height:66px!important;max-height:120px!important;font-size:16px!important;line-height:1.45!important}
  .layout.ticket-mode .compose .hc-compose-toolbar{align-items:flex-start!important;gap:7px!important}
  .layout.ticket-mode .compose .hc-compose-actions{width:100%!important}
  .layout.ticket-mode .compose .hc-quick-replies{max-width:none!important;flex:1 1 auto!important;min-width:0!important}
  .layout.ticket-mode .compose .assist{display:flex!important;flex-wrap:nowrap!important;overflow-x:auto!important}
  .layout.ticket-mode .compose .actions #send{width:100%!important;min-width:0!important}
  .layout.ticket-mode .details{top:99px!important;bottom:38px!important;width:min(430px,calc(100vw - 12px))!important;max-width:100%!important}
  .layout.ticket-mode .details-scrim{inset:99px 0 38px!important}
  .hc-agent-footer{height:38px!important;min-height:38px!important;padding:0 9px!important;font-size:9px!important}
}
@media (max-width:420px), (max-device-width:420px) {
  .layout.ticket-mode .hc-handoff-meta-grid{grid-template-columns:minmax(0,1fr)!important}
  .layout.ticket-mode .hc-handoff-stats{grid-template-columns:repeat(2,minmax(0,1fr))!important}
  .layout.ticket-mode .hc-handoff-brief-panel>summary{align-items:flex-start!important}
  .layout.ticket-mode .hc-handoff-brief-panel>summary>small{width:100%!important}
  .layout.ticket-mode .chathead>div:first-child strong{max-width:38vw!important}
  .layout.ticket-mode .chathead .btn{padding:6px!important}
}
</style>
<style id="hc-agent-workspace-ui-polish-v1">
/* Focused visual polish for the existing Agent Desk layout; no workspace regions are moved. */
body .top{box-shadow:0 2px 14px rgba(18,32,54,.08)!important}
body .top .btn,body .hc-top-nav a{min-height:34px!important;border-radius:8px!important;transition:background .15s,border-color .15s,transform .15s}
body .top .btn:hover,body .hc-top-nav a:hover{transform:translateY(-1px)!important;border-color:#7892af!important}
body .side{background:#f8fafc!important}
body .side-heading{min-height:82px!important;padding:16px 17px!important;background:#fff!important}
body .inbox-stats{gap:8px!important;padding:10px 12px!important}
body .inbox-stat{min-width:0;padding:10px 9px!important;border-radius:10px!important;background:#fff!important;box-shadow:0 1px 3px rgba(20,34,58,.025)}
body .inbox-stat strong{font-size:17px!important;letter-spacing:-.02em}
body .tabs{gap:6px!important;padding-inline:10px!important}
body .tab{min-height:37px!important;border-radius:8px!important;font-size:10px!important}
body .ticket{margin:4px 2px!important;padding:11px!important;border:1px solid transparent!important;border-radius:10px!important;transition:background .14s,border-color .14s,box-shadow .14s}
body .ticket:hover{border-color:#e1e7f0!important;background:#fff!important}
body .ticket.sel{border-color:#d5d2ff!important;background:#f0efff!important;box-shadow:inset 3px 0 #625cf5,0 2px 8px rgba(40,45,90,.04)!important}
body .layout{background:#fff!important}
body .home-overview{padding:24px!important}
body .home-welcome{border-radius:14px!important;box-shadow:0 8px 22px rgba(20,36,66,.11)}
body .home-metrics{gap:12px!important}
body .home-metrics article{border-radius:12px!important;box-shadow:0 2px 8px rgba(20,34,58,.035);transition:transform .15s,border-color .15s}
body .home-metrics article:hover{transform:translateY(-2px);border-color:#d7d5ff}
body .home-ticket-card{border-radius:11px!important;transition:transform .14s,border-color .14s,box-shadow .14s}
body .home-ticket-card:hover{transform:translateY(-1px);box-shadow:0 5px 16px rgba(26,38,62,.06)}
body .chathead{min-height:68px!important;padding:11px 18px!important;box-shadow:0 1px 5px rgba(16,32,54,.035)}
body .chatbody{gap:13px!important;padding:20px!important}
body .msg-content{border-radius:12px!important;padding:11px 14px!important;box-shadow:0 1px 3px rgba(20,34,58,.035);font-size:12px!important}
body .msg.agent .msg-content{border-color:#dedbff!important;background:#f1f0ff!important}
body .compose{padding:12px 16px 14px!important}
body .compose textarea{border-radius:11px!important;line-height:1.55!important;transition:border-color .15s,box-shadow .15s}
body .compose textarea:focus{border-color:#8279eb!important;box-shadow:0 0 0 3px rgba(98,92,245,.12)!important;outline:0!important}
body .compose .actions #send{border-radius:9px!important;font-weight:750!important}
body .details{background:#fbfcfe!important}
body .hc-right-section{border-radius:11px!important;box-shadow:0 1px 4px rgba(20,34,58,.025)}
body button:focus-visible,body a:focus-visible,body input:focus-visible,body textarea:focus-visible,body select:focus-visible{outline:3px solid rgba(98,92,245,.28)!important;outline-offset:2px!important}
@media(max-width:900px){body .home-overview{padding:16px!important}body .chatbody{padding:14px!important}body .home-metrics{grid-template-columns:repeat(2,minmax(0,1fr))!important}}
@media(max-width:600px){body .top{gap:9px!important;padding-inline:10px!important}body .hc-top-brand>span{display:none!important}body .home-ticket-list{grid-template-columns:1fr!important}body .home-metrics{gap:8px!important}body .home-metrics article{padding:11px!important}body .chathead{padding:9px 12px!important}body .chatbody{padding:12px!important}body .msg{max-width:96%!important}}
@media(prefers-reduced-motion:reduce){body *{transition:none!important;scroll-behavior:auto!important}}
</style>
<link rel="stylesheet" id="hc-agent-workspace-redesign-css" href="<?php echo esc_url(plugin_dir_url(__FILE__) . 'assets/css/hc-agent-workspace-redesign.css?ver=' . (is_file(plugin_dir_path(__FILE__) . 'assets/css/hc-agent-workspace-redesign.css') ? filemtime(plugin_dir_path(__FILE__) . 'assets/css/hc-agent-workspace-redesign.css') : '1')); ?>">
<style id="hc-agent-v148-upgrade">
/* Compact composer with in-place, context-aware quick reply suggestions. */
.layout.ticket-mode .compose{max-height:27dvh!important;min-height:0!important;padding:7px 12px calc(7px + env(safe-area-inset-bottom))!important;gap:6px!important}
.layout.ticket-mode .compose textarea#replyText{min-height:44px!important;max-height:94px!important;padding:9px 12px!important;line-height:1.45!important;font-size:12px!important;resize:vertical!important}
.hc-compose-toolbar-legacy,.hc-send-compat{display:none!important}
.hc-compose-actions{min-height:0!important}
.hc-quick-replies-label{font-size:10px;color:#758198;font-weight:700}
.hc-quick-reply-suggestions{display:flex;flex-wrap:wrap;align-items:stretch;gap:7px;margin:3px 0 5px;max-height:94px;overflow:auto}
.hc-quick-reply-suggestions[hidden]{display:none!important}
.hc-quick-reply-suggestion-head{flex:0 0 100%;color:#8490a3;font-size:9px;font-weight:800;letter-spacing:.06em;text-transform:uppercase}
.hc-quick-reply-chip{display:flex;flex:0 1 auto;flex-direction:column;gap:3px;min-width:100px;max-width:min(260px,100%);padding:7px 10px;border:1px solid #e0e6f0;border-radius:9px;background:#fff;color:#44536b;text-align:left;cursor:pointer}
.hc-quick-reply-chip:hover,.hc-quick-reply-chip:focus-visible{border-color:#aaa4f4;background:#f7f6ff;outline:none}
.hc-quick-reply-chip span{font-size:9px;font-weight:800;color:#6c63c9}
.hc-quick-reply-chip strong{font-size:10px;font-weight:600;line-height:1.35;color:#34445b;white-space:normal}
.layout.ticket-mode .chatbody{align-items:stretch!important;gap:9px!important;padding:18px clamp(12px,2.6vw,32px)!important;background:#f6f8fc!important}
.layout.ticket-mode .msg{display:flex!important;flex-direction:column!important;align-self:flex-start!important;align-items:stretch!important;gap:0!important;width:fit-content!important;max-width:min(82%,720px)!important;margin:0!important}
.layout.ticket-mode .msg.agent{align-self:flex-end!important}
.layout.ticket-mode .msg .msg-author{display:flex!important;align-items:center!important;gap:7px!important;min-height:27px!important;margin:0 0 5px!important}
.layout.ticket-mode .msg .msg-avatar{display:grid!important;place-items:center!important;flex:0 0 26px!important;width:26px!important;height:26px!important;margin:0!important;border-radius:50%!important;background:#e8ecfb!important;color:#4f5e9d!important;font-size:10px!important;font-weight:800!important}
.layout.ticket-mode .msg .msg-author-copy{display:flex!important;align-items:baseline!important;gap:6px!important;flex-wrap:wrap!important;min-width:0}
.layout.ticket-mode .msg .msg-author-copy strong{font-size:11px!important;color:#526078!important}
.layout.ticket-mode .msg .msg-role{font-size:9px!important;color:#98a2b2!important}
.layout.ticket-mode .msg .msg-time{margin-left:6px!important;color:#94a3b8!important;font-size:9px!important;white-space:nowrap!important}
.layout.ticket-mode .msg .msg-content{display:block!important;width:auto!important;min-width:0!important;max-width:100%!important;padding:10px 13px!important;border:1px solid #e0e7f1!important;border-radius:13px 13px 13px 4px!important;background:#fff!important;color:#28354c!important;box-shadow:0 1px 3px rgba(15,23,42,.04)!important;font-size:13px!important;line-height:1.6!important;text-align:left!important;overflow-wrap:anywhere!important;white-space:normal!important}
.layout.ticket-mode .msg.agent .msg-content{border-color:#d9e2ff!important;border-radius:13px 13px 4px 13px!important;background:#eaf0ff!important}
.layout.ticket-mode .msg.note .msg-content{border-color:#f1dfaa!important;background:#fff9e9!important}
.layout.ticket-mode .msg.ai .msg-content{border-color:#e0def4!important;background:#f0effb!important}
.layout.ticket-mode .msg .msg-text{font-size:13px!important;line-height:1.6!important;white-space:pre-wrap!important}
.layout.ticket-mode .msg .msg-footer{display:none!important}
.layout.ticket-mode .msg.is-grouped .msg-author{display:none!important}
.layout.ticket-mode .msg.is-grouped .msg-content{border-radius:8px 13px 13px 8px!important}
.layout.ticket-mode .msg.system{align-self:center!important;max-width:min(720px,92%)!important}
.layout.ticket-mode .msg.system .msg-content{padding:7px 12px!important;border-radius:999px!important;background:#edf1f7!important;color:#61718a!important;font-size:10px!important;text-align:center!important}
@media(max-width:760px){
 .layout.ticket-mode .compose{max-height:30dvh!important;padding:7px 9px calc(7px + env(safe-area-inset-bottom))!important}
 .layout.ticket-mode .compose textarea#replyText{min-height:44px!important;max-height:82px!important;font-size:16px!important}
 .layout.ticket-mode .msg{max-width:96%!important}
 .layout.ticket-mode .msg .msg-content{padding:9px 11px!important;font-size:12px!important}
 .hc-quick-reply-chip{min-width:90px;max-width:100%}
}
</style><style id="hc-agent-v149-hck-chat-quick-replies">
/* HCK-native chat markup: avatar, sender/role/time row, then a separate message bubble. */
.layout.ticket-mode .chatbody{display:flex!important;flex-direction:column!important;align-items:stretch!important;gap:10px!important;padding:18px clamp(12px,2.6vw,34px)!important;background:#f6f8fc!important}
.layout.ticket-mode .msg.hck-admin-msg{display:grid!important;grid-template-columns:30px minmax(0,1fr)!important;align-items:start!important;gap:8px!important;width:fit-content!important;max-width:min(82%,760px)!important;align-self:flex-start!important;margin:0!important;padding:0!important;border:0!important;background:transparent!important;box-shadow:none!important}
.layout.ticket-mode .msg.hck-admin-msg .hck-admin-msg-avatar{grid-column:1!important;grid-row:1!important;display:grid!important;place-items:center!important;width:27px!important;height:27px!important;min-width:27px!important;margin:1px 0 0!important;border-radius:50%!important;background:#e8ecfb!important;color:#4f5e9d!important;font-size:10px!important;font-weight:850!important}
.layout.ticket-mode .msg.hck-admin-msg .hck-admin-msg-content{grid-column:2!important;grid-row:1!important;display:flex!important;flex-direction:column!important;gap:0!important;min-width:0!important;max-width:100%!important}
.layout.ticket-mode .msg.hck-admin-msg .hck-admin-msg-head{display:flex!important;align-items:baseline!important;gap:7px!important;flex-wrap:wrap!important;min-height:20px!important;margin:0 0 5px!important;padding:0 2px!important}
.layout.ticket-mode .msg.hck-admin-msg .hck-admin-msg-head strong{color:#526078!important;font-size:11px!important;font-weight:800!important}
.layout.ticket-mode .msg.hck-admin-msg .hck-role{display:inline-flex!important;padding:2px 6px!important;border-radius:5px!important;background:#f0f2f7!important;color:#8894a8!important;font-size:8px!important;font-style:normal!important;font-weight:750!important}
.layout.ticket-mode .msg.hck-admin-msg .hck-msg-time{margin-left:auto!important;color:#98a3b3!important;font-size:9px!important;white-space:nowrap!important}
.layout.ticket-mode .msg.hck-admin-msg .hck-admin-msg-body{display:block!important;width:fit-content!important;max-width:100%!important;padding:10px 13px!important;border:1px solid #e0e7f1!important;border-radius:13px 13px 13px 4px!important;background:#fff!important;color:#28354c!important;box-shadow:0 1px 3px rgba(15,23,42,.045)!important;font-size:13px!important;line-height:1.6!important;overflow-wrap:anywhere!important;white-space:normal!important}
.layout.ticket-mode .msg.hck-admin-msg .hck-msg-text{font-size:13px!important;line-height:1.6!important;white-space:pre-wrap!important;overflow-wrap:anywhere!important}
.layout.ticket-mode .msg.hck-admin-msg .hck-admin-msg-files{display:grid!important;gap:7px!important;margin-top:9px!important}
.layout.ticket-mode .msg.hck-admin-msg .hck-file-link{display:inline-flex!important;align-items:center!important;gap:7px!important;max-width:100%!important;padding:7px 9px!important;border:1px solid #dfe5ef!important;border-radius:8px!important;background:#fff!important;color:#55647c!important;font-size:10px!important;text-decoration:none!important;overflow-wrap:anywhere!important}
.layout.ticket-mode .msg.hck-admin-msg-admin{grid-template-columns:minmax(0,1fr) 30px!important;align-self:flex-end!important}
.layout.ticket-mode .msg.hck-admin-msg-admin .hck-admin-msg-avatar{grid-column:2!important;background:#e8ecfb!important;color:#4f5e9d!important}
.layout.ticket-mode .msg.hck-admin-msg-admin .hck-admin-msg-content{grid-column:1!important;text-align:left!important}
.layout.ticket-mode .msg.hck-admin-msg-admin .hck-admin-msg-head{justify-content:flex-end!important}
.layout.ticket-mode .msg.hck-admin-msg-admin .hck-admin-msg-body{margin-left:auto!important;border-color:#d9e2ff!important;border-radius:13px 13px 4px 13px!important;background:#eaf0ff!important;color:#283b63!important}
.layout.ticket-mode .msg.hck-admin-msg-internal .hck-admin-msg-body{border-color:#f1dfaa!important;background:#fff9e9!important}
.layout.ticket-mode .msg.hc-ai-summary-message .hck-admin-msg-body,.layout.ticket-mode .msg.ai .hck-admin-msg-body{border-color:#e0def4!important;background:#f0effb!important}
.layout.ticket-mode .msg.is-grouped .hck-admin-msg-head{visibility:hidden!important;height:0!important;min-height:0!important;margin:0!important;overflow:hidden!important}
.layout.ticket-mode .msg.is-grouped .hck-admin-msg-body{border-radius:8px 13px 13px 8px!important}
.layout.ticket-mode .msg.hck-admin-system-msg{display:block!important;align-self:center!important;max-width:min(90%,720px)!important;padding:0!important;border:0!important;background:transparent!important}
.layout.ticket-mode .msg.hck-admin-system-msg .hck-admin-msg-body{padding:7px 12px!important;border:1px solid #e1e7f0!important;border-radius:999px!important;background:#edf1f7!important;color:#6f7e93!important;font-size:10px!important;text-align:center!important;box-shadow:none!important}
.layout.ticket-mode .msg.hck-admin-system-msg .hck-msg-text{font-size:10px!important}
.layout.ticket-mode .compose{max-height:30dvh!important;min-height:0!important;padding:8px 12px calc(8px + env(safe-area-inset-bottom))!important;gap:7px!important}
.layout.ticket-mode .compose textarea#replyText{min-height:48px!important;max-height:92px!important;padding:10px 12px!important;font-family:inherit!important;font-size:13px!important;line-height:1.5!important;resize:vertical!important}
#composer .hc-compose-toolbar-legacy{display:flex!important;align-items:center!important;justify-content:flex-start!important;min-height:28px!important;margin:0!important;padding:0!important;border:0!important;background:transparent!important;box-shadow:none!important}
#composer .hc-compose-toolbar-legacy .hc-compose-modes{display:flex!important;gap:6px!important}
#composer .hc-compose-toolbar-legacy .hc-compose-mode{min-height:27px!important;padding:5px 9px!important;border:1px solid #e3e7f0!important;border-radius:7px!important;background:#fff!important;color:#64728a!important;font-size:9px!important;font-weight:750!important}
#composer .hc-compose-toolbar-legacy .hc-compose-mode.active{border-color:#d5d2f7!important;background:#f3f2ff!important;color:#514ac0!important}
#composer .hc-compose-toolbar-legacy .hc-compose-actions{display:none!important}
#composer .hc-send-compat,#composer .hc-send-compat[hidden],#composer #send,#composer #send[hidden]{display:none!important;visibility:hidden!important;pointer-events:none!important}
.hc-quick-reply-suggestions{display:grid!important;grid-template-columns:minmax(0,1fr)!important;gap:5px!important;width:100%!important;max-height:112px!important;overflow-y:auto!important;overflow-x:hidden!important;padding:6px!important;border:1px solid #e3e7f0!important;border-radius:9px!important;background:#f8f9fc!important;scrollbar-width:thin!important}
.hc-quick-reply-suggestions[hidden]{display:none!important}
.hc-quick-reply-suggestion-head{color:#8994a6!important;font-size:8px!important;font-weight:850!important;letter-spacing:.08em!important;text-transform:uppercase!important}
.hc-quick-reply-chip{display:block!important;width:100%!important;min-width:0!important;max-width:100%!important;padding:7px 9px!important;border:1px solid #e5e9f1!important;border-radius:7px!important;background:#fff!important;color:#46546a!important;text-align:left!important;cursor:pointer!important}
.hc-quick-reply-chip:hover,.hc-quick-reply-chip:focus-visible{border-color:#bdb8ef!important;background:#f8f7ff!important;outline:none!important}
.hc-quick-reply-chip span{display:block!important;color:#46546a!important;font-size:10px!important;font-weight:600!important;line-height:1.45!important;white-space:normal!important;overflow-wrap:anywhere!important}
.hc-agent-alert-control{display:inline-flex!important;align-items:center!important;position:relative!important;z-index:30!important}
#hcAgentAlertToggle{min-height:34px!important;padding:7px 10px!important;border:1px solid #e0e5ef!important;border-radius:9px!important;background:#fff!important;color:#4a5870!important;font-family:inherit!important;font-size:11px!important;font-weight:750!important}
#hcAgentAlertSettings{font-family:inherit!important;max-height:min(75vh,560px)!important;overflow:auto!important}
.layout.ticket-mode .assist{display:flex!important;align-items:center!important;gap:7px!important;margin-top:5px!important}
.layout.ticket-mode .assist .btn{min-width:32px!important;width:32px!important;height:31px!important}
html,body{font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",Arial,sans-serif!important}
button,input,textarea,select{font-family:inherit}
@media(max-width:760px){
 .layout.ticket-mode .chatbody{padding:12px 9px!important;gap:8px!important}
 .layout.ticket-mode .msg.hck-admin-msg{max-width:96%!important}
 .layout.ticket-mode .msg.hck-admin-msg .hck-admin-msg-body{padding:9px 10px!important;font-size:12px!important}
 .layout.ticket-mode .msg.hck-admin-msg .hck-msg-text{font-size:12px!important}
 .layout.ticket-mode .compose{max-height:34dvh!important;padding:7px 8px calc(7px + env(safe-area-inset-bottom))!important}
 .layout.ticket-mode .compose textarea#replyText{min-height:46px!important;max-height:84px!important;font-size:16px!important}
 .hc-quick-reply-suggestions{max-height:88px!important}
 .hc-agent-alert-control{position:static!important}
 #hcAgentAlertSettings{position:fixed!important;top:64px!important;right:10px!important;left:10px!important;width:auto!important;max-width:none!important}
}
</style><link rel="stylesheet" id="hc-agent-chat-standard-css" href="<?php echo esc_url(plugin_dir_url(__FILE__) . 'assets/css/hc-agent-chat-standard.css?ver=' . (is_file(plugin_dir_path(__FILE__) . 'assets/css/hc-agent-chat-standard.css') ? filemtime(plugin_dir_path(__FILE__) . 'assets/css/hc-agent-chat-standard.css') : '1')); ?>"><link rel="stylesheet" id="hc-platform-typography-css" href="<?php echo esc_url(plugin_dir_url(__FILE__) . 'assets/css/hc-platform-typography.css?ver=' . (is_file(plugin_dir_path(__FILE__) . 'assets/css/hc-platform-typography.css') ? filemtime(plugin_dir_path(__FILE__) . 'assets/css/hc-platform-typography.css') : '1')); ?>"><link rel="stylesheet" id="hc-agent-dashboard-polish-css" href="<?php echo esc_url(plugin_dir_url(__FILE__) . 'assets/css/hc-agent-dashboard-polish.css?ver=' . (is_file(plugin_dir_path(__FILE__) . 'assets/css/hc-agent-dashboard-polish.css') ? filemtime(plugin_dir_path(__FILE__) . 'assets/css/hc-agent-dashboard-polish.css') : '1')); ?>"></head><body><header class="top">'
<div class="hc-top-brand"><a class="agent-home-link" id="agentHomeLink" href="<?php echo esc_url(home_url('/support-agent/')); ?>" title="Support Agent Home"><i class="fa-solid fa-headset"></i><span>Support Agent</span></a><span>HelpCenter Workspace</span></div><nav class="hc-top-nav" aria-label="Agent workspace navigation"><a href="<?php echo esc_url(home_url('/ticket/agent/')); ?>" target="_blank" rel="noopener"><i class="fa-solid fa-ticket"></i> HCK Ticket Desk <i class="fa-solid fa-arrow-up-right-from-square"></i></a></nav><div class="agent"><?php if (class_exists('HC_Agent_Announcements')) { HC_Agent_Announcements::render_agent_button($nonce, $ajax); } ?><?php if (class_exists('HC_Agent_Bug_Reports')) { HC_Agent_Bug_Reports::render_agent_button($nonce, $ajax); } ?><button class="hc-agent-profile-trigger" id="hcAgentProfileOpen" type="button" aria-label="Open my agent profile" title="My profile"><span class="avatar"><?php echo esc_html(mb_strtoupper(mb_substr($u->display_name?:$u->user_login,0,1))); ?></span><span class="hc-agent-profile-trigger-label">My profile</span></button><span class="hc-agent-user-name"><?php echo esc_html($u->display_name?:$u->user_login); ?></span><span class="hc-connection-state is-checking" id="connectionStatus" role="status" aria-live="polite"><i></i><span>Checking connection…</span><small id="connectionUptime" aria-label="Current local time">--:--:--</small></span><button class="btn availability-control" id="availability" type="button" role="switch" aria-checked="false"><span class="availability-switch-track" aria-hidden="true"><span class="availability-switch-thumb"></span></span><span class="availability-label">Offline</span></button><button class="btn" onclick="location.href='<?php echo esc_js(wp_logout_url(home_url('/support-agent/login/'))); ?>'"><i class="fa-solid fa-right-from-bracket"></i> Sign out</button></div></header><div class="hc-connection-warning" id="connectionWarning" role="alert" hidden></div><div class="hc-agent-profile-overlay" id="hcAgentProfileModal" hidden>
 <div class="hc-agent-profile-backdrop" data-agent-profile-close></div>
 <section class="hc-agent-profile-dialog" role="dialog" aria-modal="true" aria-labelledby="hcAgentProfileTitle">
  <header class="hc-agent-profile-dialog-head"><div><span class="eyebrow">PERSONAL WORKSPACE</span><h2 id="hcAgentProfileTitle">My agent profile</h2><p>Your performance snapshot, account details and shared workload.</p></div><button type="button" class="hc-agent-profile-close" data-agent-profile-close aria-label="Close profile"><i class="fa-solid fa-xmark"></i></button></header>
  <div class="hc-agent-profile-body">
   <section class="hc-agent-profile-identity">
    <img src="<?php echo esc_url(get_avatar_url($u->ID,array('size'=>112))); ?>" alt="<?php echo esc_attr($u->display_name?:$u->user_login); ?>" class="hc-agent-profile-photo">
    <div class="hc-agent-profile-identity-main"><span class="hc-agent-profile-kicker">SUPPORT AGENT</span><h3><?php echo esc_html($u->display_name?:$u->user_login); ?></h3><p><?php echo esc_html($u->user_email); ?></p><div class="hc-agent-profile-tags"><span id="hcAgentProfileStatus" class="hc-agent-profile-status"><i></i> Checking status</span><span class="hc-agent-profile-id">Agent ID · #<?php echo (int)$u->ID; ?></span></div></div>
    <div class="hc-agent-profile-member"><small>MEMBER SINCE</small><strong><?php echo esc_html($u->user_registered?wp_date('M j, Y',strtotime($u->user_registered.' UTC')):'—'); ?></strong></div>
   </section>
   <div class="hc-agent-profile-stats" aria-label="Agent performance summary">
    <article><span><i class="fa-solid fa-comments"></i> HelpCenter active</span><strong id="hcProfileHelpcenterActive">—</strong><small>Assigned conversations</small></article>
    <article><span><i class="fa-solid fa-ticket"></i> HCK active</span><strong id="hcProfileHckActive">—</strong><small>Assigned tickets</small></article>
     <article><span><i class="fa-solid fa-comments"></i> HelpCenter limit</span><strong id="hcProfileCapacity">—</strong><small id="hcProfileCapacityCaption">Active conversations / limit</small></article>
     <article><span><i class="fa-solid fa-ticket"></i> HCK limit</span><strong id="hcProfileHckCapacity">—</strong><small>Active tickets / limit</small></article>
    <article><span><i class="fa-solid fa-circle-check"></i> Completed</span><strong id="hcProfileCompleted">—</strong><small>Recorded completed work</small></article>
    <article><span><i class="fa-regular fa-paper-plane"></i> Public replies</span><strong id="hcProfileReplies">—</strong><small>Messages sent by you</small></article>
    <article><span><i class="fa-solid fa-lock"></i> Private notes</span><strong id="hcProfileNotes">—</strong><small>Internal team notes</small></article>
    <article><span><i class="fa-solid fa-folder-open"></i> Assigned work</span><strong id="hcProfileAssignedTotal">—</strong><small>HelpCenter + HCK records</small></article>
   </div>
   <section class="hc-agent-profile-lower">
     <div class="hc-agent-profile-card hc-agent-profile-capacity-card"><header><div><span class="eyebrow">PRODUCT WORKLOAD</span><h4>Independent capacity use</h4></div></header><div class="hc-agent-profile-product-capacity"><div><strong>HelpCenter conversations</strong><b id="hcProfileActiveFraction">—</b></div><div class="hc-agent-profile-meter" id="hcProfileMeter" role="progressbar" aria-label="HelpCenter conversation workload" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span id="hcProfileMeterFill"></span></div></div><div class="hc-agent-profile-product-capacity"><div><strong>HCK tickets</strong><b id="hcProfileHckFraction">—</b></div><div class="hc-agent-profile-meter" id="hcProfileHckMeter" role="progressbar" aria-label="HCK ticket workload" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span id="hcProfileHckMeterFill"></span></div></div><p>Agent identity and availability are shared, while HelpCenter and HCK have separate active-work limits.</p></div>
    <div class="hc-agent-profile-card hc-agent-profile-account-card"><header><div><span class="eyebrow">ACCOUNT DETAILS</span><h4>Your account</h4></div><i class="fa-solid fa-id-card"></i></header><dl><div><dt>Login ID</dt><dd><?php echo esc_html($u->user_login); ?></dd></div><div><dt>Email address</dt><dd><?php echo esc_html($u->user_email); ?></dd></div><div><dt>Role</dt><dd><?php echo in_array('hc_support_manager',(array)$u->roles,true) ? 'HelpCenter Support Manager' : 'HelpCenter Support Agent'; ?></dd></div><div><dt>Available today</dt><dd id="hcProfileAvailableToday">—</dd></div><div><dt>Last active</dt><dd id="hcProfileLastSeen">—</dd></div></dl></div>
   </section>
   <?php if (class_exists('HC_Agent_Team_Management')) { HC_Agent_Team_Management::render_agent_profile_panel($u->ID); } ?>
   <div class="hc-agent-profile-footnote"><i class="fa-solid fa-shield-halved"></i><span>This profile is private to your signed-in agent account. Statistics are read from your own HelpCenter and HCK records.</span><button type="button" data-agent-profile-close>Done</button></div>
  </div>
 </section>
</div><form class="hc-global-search" id="hcGlobalSearchForm" role="search"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input id="ticketSearch" type="search" placeholder="Search customers, emails, conversations and all tickets…" autocomplete="off" aria-label="Search all support records"><button type="submit" id="globalSearchSubmit"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span>Search</span></button></form><div class="layout home-mode" id="layout"><aside class="side"><div class="side-heading"><div><span class="eyebrow">WORKSPACE</span><h2 id="sideTitle">Workspace</h2><p id="sideSubtitle">Your assigned conversations</p></div><button class="icon-btn" type="button" id="refreshTickets" aria-label="Refresh tickets" title="Refresh tickets"><i class="fa-solid fa-rotate"></i></button></div><div class="inbox-stats"><div class="inbox-stat"><span class="stat-dot purple"></span><strong id="assignedCount">—</strong><small>Assigned</small></div><div class="inbox-stat"><span class="stat-dot green"></span><strong id="closedCount">—</strong><small>Closed</small></div><div class="inbox-stat"><span class="stat-dot blue"></span><strong id="messageCount">—</strong><small>Messages</small></div></div><div class="tabs"><button class="tab active" data-tab="assigned"><i class="fa-solid fa-inbox"></i> Assigned to Me</button><button class="tab" data-tab="created"><i class="fa-solid fa-folder-plus"></i> Created</button><button class="tab" data-tab="closed"><i class="fa-solid fa-check-double"></i> Closed by Me</button></div><div class="list" id="tickets"><div class="empty">Loading tickets…</div></div></aside><main class="main"><section class="hc-global-search-page" id="hcSearchResultsPage" hidden><header class="hc-global-search-page-head"><div><span class="eyebrow">UNIFIED SUPPORT SEARCH</span><h1>Search support records</h1><p id="hcSearchSubtitle">Search HelpCenter conversations, HCK tickets and follow-ups.</p></div><button type="button" class="btn" id="hcSearchBack"><i class="fa-solid fa-arrow-left"></i> Back to workspace</button></header><form class="hc-search-page-form" id="hcSearchPageForm" role="search"><label for="hcSearchPageInput">Search all support records</label><div class="hc-search-page-input-wrap"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input id="hcSearchPageInput" type="search" maxlength="120" placeholder="Customer name, email, ticket number or message…" autocomplete="off"><button type="submit" id="hcSearchPageSubmit"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span>Search</span></button></div></form><div class="hc-search-counts" id="hcSearchCounts"></div><div id="hcSearchResults" class="hc-search-results" role="region" aria-live="polite" aria-label="Search results"><div class="hc-search-empty"><i class="fa-solid fa-magnifying-glass"></i><strong>Search your support history</strong><span>Enter a customer, email, ticket number or message.</span></div></div></section><section class="home-overview" id="homeOverview"><div class="home-welcome">
 <div class="home-welcome-copy">
  <span class="eyebrow">HELP CENTER · AGENT DESK</span>
  <h1>Welcome back, <?php echo esc_html($u->display_name?:$u->user_login); ?></h1>
   <p>Your HelpCenter conversations, customer follow-ups and product-specific workload at a glance.</p>
  <div class="hc-agent-hero-actions">
   <a class="hc-agent-hero-primary" href="#homeTickets"><i class="fa-solid fa-inbox" aria-hidden="true"></i> View my queue</a>
   <a class="hc-agent-hero-secondary" href="<?php echo esc_url(home_url('/ticket/agent/')); ?>" target="_blank" rel="noopener"><i class="fa-solid fa-ticket" aria-hidden="true"></i> Open HCK Ticket Desk <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
  </div>
 </div>
 <div class="hc-agent-hero-aside" aria-label="Workspace information">
  <span class="hc-agent-hero-aside-icon"><i class="fa-solid fa-headset" aria-hidden="true"></i></span>
  <strong>Support workspace</strong>
  <small>HelpCenter conversations are managed here. HCK tickets remain in their dedicated desk.</small>
 </div>
</div><div class="home-metrics"><article><span><i class="fa-solid fa-inbox"></i> Active HelpCenter</span><strong id="homeAssignedCount">—</strong><small>Active conversations</small></article><article><span><i class="fa-solid fa-circle-check"></i> Closed by me</span><strong id="homeClosedCount">—</strong><small>Completed conversations</small></article><article><span><i class="fa-solid fa-envelope"></i> Unread replies</span><strong id="homeUnreadCount">—</strong><small>Customer messages waiting</small></article><article><span><i class="fa-solid fa-stopwatch"></i> SLA at risk</span><strong id="homeSlaCount">—</strong><small>Linked HCK tickets only</small></article></div>
<?php if (class_exists('HC_Operations_Console')) { HC_Operations_Console::render_agent_performance_dashboard((int) $u->ID, home_url('/support-agent/')); } ?>
<section class="hc-agent-capacity-panel" aria-labelledby="hcAgentCapacityTitle">
 <div class="hc-agent-capacity-head">
  <div><span class="eyebrow">PRODUCT-SPECIFIC LIMITS</span><h2 id="hcAgentCapacityTitle">Your workload overview</h2><p>HelpCenter conversations and HCK tickets use separate active-work limits. Your agent availability is shared.</p></div>
  <div class="hc-agent-capacity-total"><strong id="hcAgentSharedCount">—</strong><span>of <b id="hcAgentSharedCapacity">—</b> HelpCenter slots</span></div>
 </div>
 <div class="hc-agent-capacity-track" id="hcAgentCapacityTrack" role="progressbar" aria-label="HelpCenter conversation workload" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span id="hcAgentSharedProgress"></span></div>
 <div class="hc-agent-capacity-breakdown">
  <div><span class="hc-agent-breakdown-icon hc-agent-breakdown-helpcenter"><i class="fa-solid fa-comments" aria-hidden="true"></i></span><span><small>HelpCenter</small><strong id="hcAgentHelpcenterWorkload">—</strong></span><em>Active / capacity</em></div>
  <div><span class="hc-agent-breakdown-icon hc-agent-breakdown-hck"><i class="fa-solid fa-ticket" aria-hidden="true"></i></span><span><small>HCK Tickets</small><strong id="hcAgentHckWorkload">—</strong></span><em>Active / capacity</em></div>
  <div><span class="hc-agent-breakdown-icon hc-agent-breakdown-time"><i class="fa-regular fa-clock" aria-hidden="true"></i></span><span><small>Available today</small><strong id="hcAgentAvailableToday">—</strong></span><em>Time marked Available</em></div>
 </div>
 <p class="hc-agent-capacity-note"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> A HelpCenter conversation does not use an HCK ticket slot, and an HCK ticket does not use a HelpCenter slot.</p>
</section>
<div class="home-list-head"><div><h2 id="homeQueueTitle">Assigned to Me</h2><p>Choose a ticket to open its conversation.</p></div><span id="homeTicketCount">0 tickets</span></div><div class="home-ticket-list" id="homeTickets"><div class="home-empty">Loading your tickets…</div></div></section><div class="empty hidden" id="blank"><h2>Select a ticket</h2><p>Choose a ticket from your list or search by ticket ID.</p></div><div id="workspace" class="hidden" style="display:flex;flex-direction:column;min-height:0;height:100%"><div class="chathead"><div><button class="btn back" id="back" type="button" aria-label="Home" title="Home"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Home</button> <button class="btn" type="button" id="toggleInbox" aria-label="Assigned conversations" title="Assigned conversations"><i class="fa-solid fa-inbox" aria-hidden="true"></i> Assigned</button> <strong id="ticketTitle">Ticket</strong> <button class="hc-title-edit" id="editTicketTitle" type="button" hidden title="Edit case title" aria-label="Edit case title"><i class="fa-solid fa-pen"></i></button><div class="muted" id="ticketMeta"></div></div><div><button class="btn hc-followup-top" type="button" id="convertLiveToHck" hidden title="Create follow-up ticket"><i class="fa-solid fa-ticket"></i><span>Create follow-up ticket</span></button> <button class="btn detail-toggle" id="toggleDetails" type="button" aria-expanded="false"><i class="fa-solid fa-circle-info"></i> Details</button> <button class="btn" id="claim" hidden><i class="fa-solid fa-hand"></i> Claim ticket</button> <button class="btn" id="close" hidden><i class="fa-solid fa-check"></i> Resolve</button></div></div><section class="hc-handoff-banner hc-followup-receipt" id="handoffBanner" hidden aria-live="polite" aria-labelledby="handoffTitle">
 <div class="hc-followup-receipt-top"><span class="hc-handoff-mark" aria-hidden="true"><i class="fa-solid fa-check"></i></span><div class="hc-handoff-copy"><span class="eyebrow">SUCCESS · FOLLOW-UP CREATED</span><h2 id="handoffTitle">HCK ticket created</h2><p id="handoffDescription">Your HelpCenter conversation has been transferred successfully.</p></div><span class="hc-followup-success-pill"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Created</span></div>
 <div class="hc-followup-ticket-reference"><span>NEW HCK TICKET</span><strong id="handoffTicketNumber">—</strong></div>
 <div class="hc-followup-receipt-status" id="handoffMeta"><span><i class="fa-solid fa-envelope" aria-hidden="true"></i><span>Customer email status</span><strong>Not confirmed</strong></span><span><i class="fa-solid fa-paper-plane" aria-hidden="true"></i><span>Follow-up email status</span><strong>Not confirmed</strong></span><span><i class="fa-solid fa-lock" aria-hidden="true"></i><span>Original conversation</span><strong>Read-only</strong></span></div>
 <div class="hc-followup-receipt-footer"><p><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> The original AI and human-support history is preserved. The private handoff brief is visible only to support agents.</p><button type="button" id="handoffContinue" class="hc-followup-continue">Continue in HCK ticket <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button></div>
</section><section class="hc-handoff-brief-panel hc-handoff-brief-card" id="hckHandoffBrief" hidden aria-label="Agent handoff brief"><header class="hc-handoff-brief-card-head"><span class="hc-handoff-brief-card-icon"><i class="fa-solid fa-clipboard-list" aria-hidden="true"></i></span><span><strong>Agent handoff brief</strong><small><i class="fa-solid fa-lock" aria-hidden="true"></i> Internal · support agents only</small></span><span class="hc-handoff-brief-card-tag">CONTEXT</span></header><div class="hc-handoff-brief-body" id="hckHandoffBriefBody"></div></section><div class="chatbody" id="messages"></div><div class="closed hidden" id="closedBanner"></div><div class="hc-agent-readonly-banner" id="hcQueueReadOnlyBanner" role="status" aria-live="polite" hidden></div><div class="compose" id="composer"><div class="hc-compose-toolbar hc-compose-toolbar-legacy"><div class="hc-compose-modes"><button type="button" class="hc-compose-mode active" data-compose-mode="reply"><i class="fa-regular fa-comment"></i> Reply</button><button type="button" class="hc-compose-mode" data-compose-mode="note"><i class="fa-solid fa-lock"></i> Private note</button></div><div class="hc-compose-actions"><span class="hc-quick-replies-label">Reply suggestions</span></div></div><textarea id="replyText" placeholder="Write a professional reply…" rows="2" aria-label="Write a reply"></textarea><div id="hcQuickReplySuggestions" class="hc-quick-reply-suggestions" hidden aria-live="polite"></div><div class="assist"><button class="btn hc-tool-icon" type="button" data-assist="grammar" data-tooltip="Grammar Check" aria-label="Grammar Check" title="Grammar Check"><i class="fa-solid fa-spell-check" aria-hidden="true"></i></button><button class="btn hc-tool-icon" type="button" data-assist="expand" data-tooltip="Expand Professionally" aria-label="Expand Professionally" title="Expand Professionally"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i></button><button class="btn hc-tool-icon" type="button" data-assist="context" data-tooltip="Rewrite Using Context" aria-label="Rewrite Using Context" title="Rewrite Using Context"><i class="fa-solid fa-comments" aria-hidden="true"></i></button><button class="btn hc-tool-icon" id="attach" type="button" data-tooltip="Attachment" aria-label="Attachment" title="Attachment"><i class="fa-solid fa-paperclip" aria-hidden="true"></i></button><input type="file" id="file" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.mp4,.webm,.txt,.csv,.pdf,.zip" hidden></div><div id="stagedAttachments" class="staged-attachments" hidden></div><div class="upload-progress" id="uploadProgress" hidden><div class="upload-progress-track"><span id="uploadProgressBar"></span></div><small id="uploadProgressText">Preparing upload…</small></div><div class="actions hc-send-compat" hidden aria-hidden="true"><button class="primary" id="send" type="button" tabindex="-1" aria-hidden="true" hidden><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Send reply</button></div></div></div></main><div class="details-scrim" id="detailsScrim"></div><div class="inbox-scrim" id="inboxScrim"></div><aside class="details" id="details">
<div class="details-mobile-head"><strong>Customer &amp; ticket context</strong><button type="button" class="icon-btn" id="closeDetails" aria-label="Close details"><i class="fa-solid fa-xmark"></i></button></div>
<div class="hc-context-heading"><div class="hc-customer-avatar" id="contextAvatar">C</div><div class="hc-context-customer"><strong id="contextCustomerName">Select a ticket</strong><small id="contextCustomerEmail">Customer profile</small></div></div>
<nav class="hc-context-icons" id="hcContextIcons" aria-label="Ticket information sections">
<button type="button" class="hc-context-icon active" data-context-view="profile" data-tooltip="Customer & ticket details" aria-label="Customer and ticket details"><i class="fa-solid fa-user-circle"></i></button>
<button type="button" class="hc-context-icon" data-context-view="previous" data-tooltip="Previous tickets" aria-label="Previous tickets"><i class="fa-solid fa-ticket"></i></button>
<button type="button" class="hc-context-icon" data-context-view="ai" data-tooltip="AI summary" aria-label="AI summary"><i class="fa-solid fa-wand-magic-sparkles"></i></button>
<button type="button" class="hc-context-icon" data-context-view="attachments" data-tooltip="Attachments" aria-label="Attachments"><i class="fa-solid fa-paperclip"></i></button>
<button type="button" class="hc-context-icon" data-context-view="history" data-tooltip="History timeline" aria-label="History timeline"><i class="fa-solid fa-clock-rotate-left"></i></button>
<button type="button" class="hc-context-icon" data-context-view="notes" data-tooltip="Internal notes and side conversations" aria-label="Internal notes and side conversations"><i class="fa-solid fa-lock"></i></button>
</nav><div class="hc-context-content" id="hcContextContent">
<section class="hc-live-support-info-card" id="hcLiveSupportInfoCard" aria-label="Live HelpCenter support conversation" hidden><div class="hc-live-support-info-icon"><i class="fa-solid fa-headset" aria-hidden="true"></i></div><div class="hc-live-support-info-copy"><div class="hc-live-support-info-title"><strong>Live support conversation</strong><span><i class="fa-solid fa-circle"></i> Active</span></div><p>This conversation started in HelpCenter. You can respond to the customer, assign or resolve the conversation, and prepare a summary. Create an HCK follow-up ticket when further support is needed.</p></div></section>
<details class="hc-right-section" data-context-section="customer" id="contextPaneCustomer" open><summary><i class="fa-solid fa-user"></i><span>Customer Information</span><i class="fa-solid fa-chevron-down"></i></summary><div class="hc-right-section-body"><div class="detail-row"><span>Name</span><strong id="detailName">—</strong></div><div class="detail-row"><span>Email</span><strong id="detailEmail">—</strong></div><div class="detail-row"><span>Phone</span><strong id="detailPhone">Not available</strong></div><div class="hc-customer-actions"><button class="btn" type="button" id="editCustomerInline"><i class="fa-solid fa-pen"></i> Edit customer</button><button class="btn" type="button" id="composeEmail"><i class="fa-regular fa-envelope"></i> Email</button></div><div id="convertLiveStatus" class="hc-live-info-card" aria-live="polite" hidden></div></div></details>
<details class="hc-right-section" data-context-section="details" id="contextPaneDetails" open><summary><i class="fa-solid fa-clipboard-list"></i><span>Overview</span><i class="fa-solid fa-chevron-down"></i></summary><div class="hc-right-section-body"><div class="hc-ticket-id"><span>Ticket ID</span><strong id="detailId">—</strong></div><div class="hc-ticket-controls"><div class="hc-field"><label class="hc-field-label" for="prioritySelect">Priority</label><select id="prioritySelect" class="hc-context-input"><option value="low">Low</option><option value="normal">Normal</option><option value="high">High</option><option value="urgent">Urgent</option></select></div><div class="hc-field"><label class="hc-field-label" for="ticketStatusSelect">Status</label><select id="ticketStatusSelect" class="hc-context-input"><option value="active">In progress</option><option value="waiting_customer">Waiting on customer</option></select></div><div class="hc-field"><label class="hc-field-label" for="subStatusSelect">Sub status</label><select id="subStatusSelect" class="hc-context-input"><option value="">Not set</option><option>New</option><option>In Progress</option><option>Awaiting Customer</option><option>Awaiting Internal Team</option><option>Resolved</option></select></div><div class="hc-field"><label class="hc-field-label" for="ticketTagsInput">Tags</label><input id="ticketTagsInput" class="hc-context-input" type="text" placeholder="Add tags, separated by commas"></div></div><span id="detailPriority" hidden>—</span><span id="detailStatus" hidden>—</span><span id="detailAssignedTo" hidden>—</span><button class="btn primary hc-save-context" id="saveTicketMeta" type="button" hidden><i class="fa-solid fa-floppy-disk"></i> Save updates</button><div class="detail-title">Assigned agent</div><div class="hc-assignment-owner">Current owner: <strong id="detailAssignedToAdditional">—</strong></div><div class="hc-assignment-picker" id="hcAssignmentPicker"><label class="hc-field-label" for="hcAssignmentPickerToggle">Reassign to</label><button type="button" class="hc-assignment-picker-toggle" id="hcAssignmentPickerToggle" aria-expanded="false"><span id="hcAssignmentPickerValue">Choose an agent or queue…</span><i class="fa-solid fa-chevron-down"></i></button><div class="hc-assignment-picker-panel" id="hcAssignmentPickerPanel" hidden><input id="assignAgentSearch" class="hc-context-input" type="search" placeholder="Search agent name, email or login…" autocomplete="off"><div id="hcAssignmentAgentOptions" class="hc-assignment-agent-options" role="listbox" aria-label="Available agents"></div></div><select id="assignAgent" class="hc-context-input" hidden><option value="0">Unassigned queue</option></select></div><button class="btn hc-save-context" type="button" id="assignTicket"><i class="fa-solid fa-user-check"></i> Reassign ticket</button><div class="detail-title">Original customer concern</div><div class="detail-card hc-issue-box" id="detailIssue">Select a ticket to view its details.</div><div class="detail-title">SLA</div><div class="hc-sla-card" id="agentSlaCard"><strong id="agentSlaLabel">SLA not scheduled</strong><small id="agentSlaDetail">A linked HCK ticket is required for an SLA countdown.</small></div></div></details>
<details class="hc-right-section" data-context-section="previous" id="contextPaneHistory"><summary><i class="fa-solid fa-ticket"></i><span>Previous Tickets</span><i class="fa-solid fa-chevron-down"></i></summary><div class="hc-right-section-body"><div class="detail-card" id="customerHistory"><span class="muted">Customer history will appear here.</span></div></div></details>
<details class="hc-right-section" data-context-section="ai"><summary><i class="fa-solid fa-wand-magic-sparkles"></i><span>AI Summary</span><i class="fa-solid fa-chevron-down"></i></summary><div class="hc-right-section-body"><button class="btn" type="button" id="generateSummary"><i class="fa-solid fa-wand-magic-sparkles"></i> Generate summary</button><div id="summarySide" class="summary-side" aria-live="polite">Generate an internal handover summary when needed.</div></div></details>
<details class="hc-right-section" data-context-section="attachments"><summary><i class="fa-solid fa-paperclip"></i><span>Attachments</span><i class="fa-solid fa-chevron-down"></i></summary><div class="hc-right-section-body"><div class="detail-card" id="detailAttachments"><span class="muted">No attachments</span></div></div></details>
<details class="hc-right-section" data-context-section="history"><summary><i class="fa-solid fa-clock-rotate-left"></i><span>History Timeline</span><i class="fa-solid fa-chevron-down"></i></summary><div class="hc-right-section-body"><div id="ticketActivity" class="hc-activity-list"><div class="muted">Open a ticket to view its history.</div></div></div></details>
<details class="hc-right-section" data-context-section="notes" id="contextPaneNotes"><summary><i class="fa-solid fa-lock"></i><span>Internal Notes &amp; Side Conversations</span><i class="fa-solid fa-chevron-down"></i><span class="hc-note-count" id="privateNoteCount">0</span></summary><div class="hc-right-section-body"><div class="hc-private-panel-head"><strong>Private agent notes</strong><button type="button" class="btn primary" id="openInternalNoteModal"><i class="fa-solid fa-plus"></i> Add note</button></div><p class="hc-private-panel-intro">Visible only to authorized support agents. These notes never appear in the customer transcript.</p><div id="privateNotesList" class="hc-private-notes"><div class="muted">Select a ticket to load internal notes.</div></div><div class="detail-title">Side conversations</div><div class="detail-card"><p class="hc-private-panel-intro">Discuss this ticket privately with another agent.</p><button type="button" class="btn" id="newSideConversation"><i class="fa-solid fa-comments"></i> Start side conversation</button></div><div id="sideConversationList" class="hc-side-list"><div class="muted">No side conversations loaded.</div></div></div></details>
</div>
</aside></div><footer class="hc-agent-footer"><span class="hc-footer-network" id="footerNetwork"><i></i><b>Checking connection</b></span><span id="footerSession">Session 00:00:00</span><span id="footerClock">--:--:--</span></footer><div class="hc-preview-modal" id="attachmentPreview" hidden role="dialog" aria-modal="true" aria-label="Attachment preview"><div class="hc-preview-backdrop" data-preview-close></div><div class="hc-preview-dialog"><div class="hc-preview-head"><strong id="previewTitle">Attachment preview</strong><button type="button" data-preview-close aria-label="Close preview"><i class="fa-solid fa-xmark"></i></button></div><div class="hc-preview-content" id="previewContent"></div><div class="hc-preview-actions" id="previewActions"><a class="btn preview-download-action" id="previewDownload" href="#" download><i class="fa-solid fa-download"></i> Download</a><button type="button" class="btn" data-preview-close><i class="fa-solid fa-xmark"></i> Cancel</button></div></div></div>
<div class="hc-crm-modal" id="hcInternalNoteModal" hidden role="dialog" aria-modal="true" aria-labelledby="hcInternalNoteTitle"><div class="hc-crm-backdrop" data-crm-close></div><div class="hc-crm-dialog"><header><div><small>PRIVATE WORKSPACE</small><h3 id="hcInternalNoteTitle">Internal note</h3></div><button type="button" class="icon-btn" data-crm-close aria-label="Close"><i class="fa-solid fa-xmark"></i></button></header><p>Only authorized support agents can see this note. It will not be sent to the customer.</p><textarea id="hcInternalNoteText" rows="5" placeholder="Record investigation steps, internal decisions or handover context…"></textarea><footer><button type="button" class="btn" data-crm-close>Cancel</button><button type="button" class="primary" id="saveInternalNote">Save private note</button></footer></div></div>
<div class="hc-crm-modal" id="hcSideConversationModal" hidden role="dialog" aria-modal="true" aria-labelledby="hcSideConversationTitle"><div class="hc-crm-backdrop" data-crm-close></div><div class="hc-crm-dialog"><header><div><small>COLLABORATION</small><h3 id="hcSideConversationTitle">Start a side conversation</h3></div><button type="button" class="icon-btn" data-crm-close aria-label="Close"><i class="fa-solid fa-xmark"></i></button></header><p>Discuss this ticket privately with another support agent. The customer cannot see this thread.</p><label for="hcSideRecipient">Send to</label><select id="hcSideRecipient"></select><label for="hcSideSubject">Subject</label><input id="hcSideSubject" type="text" maxlength="180" placeholder="What do you need help with?"><label for="hcSideMessage">Message</label><textarea id="hcSideMessage" rows="5" placeholder="Add context and a clear question…"></textarea><footer><button type="button" class="btn" data-crm-close>Cancel</button><button type="button" class="primary" id="createSideConversation">Start conversation</button></footer></div></div>
<style id="hc-followup-modal-v151">
body.hc-modal-open{overflow:hidden!important}
body>.hc-crm-modal,body>.hc-preview-modal,body>#hcFollowupConfirm{position:fixed!important;inset:0!important;z-index:100050!important;display:grid!important;place-items:center!important;padding:clamp(12px,3vw,28px)!important;overflow-y:auto!important;overscroll-behavior:contain!important;background:rgba(12,22,39,.64)!important;backdrop-filter:blur(7px)!important;-webkit-backdrop-filter:blur(7px)!important}
body>.hc-crm-modal[hidden],body>.hc-preview-modal[hidden],body>#hcFollowupConfirm[hidden]{display:none!important}
body>.hc-crm-modal .hc-crm-backdrop,body>.hc-preview-modal .hc-preview-backdrop{position:absolute!important;inset:0!important;background:transparent!important;backdrop-filter:none!important}
body>.hc-crm-modal .hc-crm-dialog{position:relative!important;z-index:1!important;width:min(620px,100%)!important;max-height:min(90dvh,820px)!important;overflow:auto!important;margin:auto!important;padding:0!important;border:1px solid #e2e8f0!important;border-radius:18px!important;background:#fff!important;box-shadow:0 30px 100px rgba(5,15,32,.34)!important;color:#17243a!important}
.hc-email-dialog .hc-email-head{display:flex!important;align-items:flex-start!important;justify-content:space-between!important;gap:18px!important;padding:24px 26px 20px!important;border-bottom:1px solid #edf0f5!important}
.hc-email-title-wrap{display:flex;align-items:flex-start;gap:14px;min-width:0}.hc-email-icon{width:44px;height:44px;flex:0 0 44px;display:grid;place-items:center;border-radius:13px;background:#edf2ff;color:#4f5fc2;font-size:18px}
.hc-email-head small{display:block;color:#6572bb;font-size:10px;font-weight:850;letter-spacing:.09em}.hc-email-head h3{margin:4px 0 4px!important;color:#1c2940!important;font-size:21px!important;line-height:1.25!important;font-weight:800!important;letter-spacing:-.035em}.hc-email-head p{margin:0!important;color:#748196!important;font-size:12px!important;line-height:1.5!important}
.hc-email-close{width:34px;height:34px;flex:0 0 34px;border:1px solid #e4e9f1;border-radius:10px;background:#fff;color:#68768b;cursor:pointer}.hc-email-close:hover{background:#f5f7fb;color:#26364e}
.hc-email-recipient{display:flex;align-items:center;gap:12px;margin:18px 26px 0;padding:13px 15px;border:1px solid #e6eaf2;border-radius:12px;background:#f8faff;min-width:0}.hc-email-recipient-icon{width:34px;height:34px;flex:0 0 34px;display:grid;place-items:center;border-radius:50%;background:#e8eefb;color:#5264b4}.hc-email-recipient>div{display:flex;flex-direction:column;gap:3px;min-width:0;flex:1}.hc-email-recipient small{font-size:9px;font-weight:850;letter-spacing:.08em;color:#8490a5}.hc-email-recipient strong{font-size:12px;color:#293950;overflow-wrap:anywhere}.hc-email-recipient span:last-child{font-size:10px;color:#7d899c}.hc-email-secure{display:inline-flex;align-items:center;gap:5px!important;white-space:nowrap;color:#4d806a!important;font-size:10px!important;font-weight:700}.hc-email-form-body{padding:20px 26px 22px}.hc-email-field{margin:0 0 19px}.hc-email-field>label,.hc-email-message-label>label{display:block;margin:0 0 7px!important;color:#34445b!important;font-size:12px!important;font-weight:750!important}.hc-email-field label span{margin-left:5px;color:#9aa5b5;font-size:9px;font-weight:650;text-transform:uppercase;letter-spacing:.04em}.hc-email-field input,.hc-email-field textarea{display:block;width:100%!important;box-sizing:border-box!important;border:1px solid #dce3ed!important;border-radius:10px!important;background:#fff!important;color:#24344b!important;padding:11px 13px!important;font:13px/1.5 Inter,system-ui,sans-serif!important;box-shadow:none!important;outline:none!important}.hc-email-field input{height:44px!important}.hc-email-field textarea{min-height:168px!important;resize:vertical!important}.hc-email-field input:focus,.hc-email-field textarea:focus{border-color:#7180d1!important;box-shadow:0 0 0 3px rgba(92,105,197,.12)!important}.hc-email-field-help{display:block;margin-top:6px;color:#8a96a8;font-size:10px;line-height:1.45}.hc-email-message-label{display:flex;align-items:center;justify-content:space-between;gap:10px}.hc-email-message-label>span{color:#8b96a8;font-size:10px;font-variant-numeric:tabular-nums}.hc-email-templates{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin:0 0 9px}.hc-email-templates>span{color:#8793a5;font-size:10px;font-weight:700;margin-right:2px}.hc-email-templates button{border:1px solid #e0e5ee;border-radius:7px;background:#fff;color:#64728a;padding:6px 8px;font-size:10px;font-weight:650;cursor:pointer}.hc-email-templates button:hover,.hc-email-templates button.active{border-color:#c8cff2;background:#f1f2ff;color:#4c59b4}.hc-email-delivery-note{display:flex;align-items:flex-start;gap:9px;padding:11px 12px;border:1px solid #e7eaf5;border-radius:9px;background:#f8f9fd;color:#69768b;font-size:10px;line-height:1.5}.hc-email-delivery-note i{margin-top:1px;color:#6472bd}.hc-email-footer{display:flex!important;align-items:center!important;justify-content:space-between!important;gap:12px!important;padding:15px 26px 18px!important;border-top:1px solid #edf0f5!important;background:#fbfcfe!important}.hc-email-footer>span{display:flex;align-items:center;gap:7px;color:#8a96a7;font-size:10px}.hc-email-footer>span i{color:#7280b8}.hc-email-footer>div{display:flex;align-items:center;gap:8px}.hc-email-cancel,.hc-email-send{min-height:40px;padding:0 14px;border-radius:9px;font-size:11px;font-weight:750;cursor:pointer}.hc-email-cancel{border:1px solid #dce3ed;background:#fff;color:#5e6c81}.hc-email-send{display:inline-flex;align-items:center;justify-content:center;gap:8px;border:1px solid #4d5dbd;background:#4d5dbd;color:#fff;box-shadow:0 4px 12px rgba(77,93,189,.18)}.hc-email-send:hover:not(:disabled){background:#3f4fae}.hc-email-send:disabled{opacity:.45;cursor:not-allowed;box-shadow:none}
body>#hcFollowupConfirm{z-index:100060!important}.hc-followup-dialog{position:relative!important;width:min(560px,100%)!important;max-height:min(90dvh,820px)!important;overflow:auto!important;margin:auto!important;border:1px solid #e1e7f0!important;border-radius:20px!important;background:#fff!important;box-shadow:0 30px 100px rgba(5,15,32,.38)!important;color:#17243a!important}.hc-followup-dialog-head{display:flex!important;align-items:flex-start!important;gap:14px!important;padding:24px 25px 19px!important;border-bottom:1px solid #edf0f5!important}.hc-followup-dialog-icon{width:46px!important;height:46px!important;flex:0 0 46px!important;border-radius:14px!important;background:#edf1ff!important;color:#5363bf!important;font-size:18px!important}.hc-followup-eyebrow{display:block;margin:0 0 5px;color:#6875bf;font-size:9px;font-weight:850;letter-spacing:.1em}.hc-followup-dialog h2{font-size:20px!important;letter-spacing:-.03em!important;font-weight:800!important}.hc-followup-dialog-head p{font-size:12px!important}.hc-followup-x{margin-left:auto;width:32px;height:32px;flex:0 0 32px;border:1px solid #e3e8f0;border-radius:9px;background:#fff;color:#6b7789;cursor:pointer}.hc-followup-confirm-details{margin:18px 25px 13px!important;padding:13px 15px!important;border:1px solid #e6eaf2!important;border-radius:11px!important;background:#f8faff!important}.hc-followup-confirm-details small{display:block;margin-bottom:5px;color:#8792a5;font-size:9px;font-weight:850;letter-spacing:.08em}.hc-followup-confirm-details strong{color:#2d3d55!important;font-size:13px!important}.hc-followup-confirm-details p{margin-top:4px!important;font-size:11px!important}.hc-followup-transfer-list{display:grid;gap:0;margin:0 25px 15px;border:1px solid #e8ecf3;border-radius:11px;overflow:hidden}.hc-followup-transfer-list>div{display:flex;align-items:center;gap:11px;padding:10px 12px;border-bottom:1px solid #edf0f5}.hc-followup-transfer-list>div:last-child{border-bottom:0}.hc-followup-transfer-list>div>i:first-child{width:30px;height:30px;display:grid;place-items:center;border-radius:9px;background:#f0f3fb;color:#6371b7}.hc-followup-transfer-list span{display:flex;flex:1;min-width:0;flex-direction:column;gap:2px}.hc-followup-transfer-list strong{font-size:11px;color:#35445b}.hc-followup-transfer-list small{font-size:10px;color:#8994a5}.hc-followup-transfer-list>div>i:last-child{color:#31936d;font-size:12px}.hc-followup-warning{margin:0 25px!important;padding:11px 12px!important;border:1px solid #f0dfb6!important;border-radius:10px!important;background:#fff9ec!important;color:#805d20!important;font-size:10px!important}.hc-followup-warning>i{margin-top:2px}.hc-followup-warning strong{display:block;margin-bottom:2px}.hc-followup-dialog-actions{padding:18px 25px 22px!important}.hc-followup-dialog-actions button{min-height:40px!important;padding:0 15px!important;border-radius:9px!important;font-size:11px!important}.hc-followup-dialog-actions .is-confirm{background:#4d5dbd!important;border-color:#4d5dbd!important;box-shadow:0 4px 12px rgba(77,93,189,.2)!important}
@media(max-width:600px){body>.hc-crm-modal,body>.hc-preview-modal,body>#hcFollowupConfirm{padding:10px!important;align-items:end!important}.hc-email-dialog{max-height:94dvh!important;border-radius:17px 17px 12px 12px!important}.hc-email-dialog .hc-email-head{padding:18px 17px 15px!important}.hc-email-title-wrap{gap:10px}.hc-email-icon{width:38px;height:38px;flex-basis:38px}.hc-email-head h3{font-size:18px!important}.hc-email-head p{font-size:11px!important}.hc-email-recipient{margin:13px 17px 0;padding:10px}.hc-email-form-body{padding:16px 17px 18px}.hc-email-field textarea{min-height:145px!important}.hc-email-templates{gap:5px}.hc-email-templates button{font-size:9px;padding:6px 7px}.hc-email-footer{align-items:stretch!important;flex-direction:column!important;padding:12px 17px 15px!important}.hc-email-footer>span{line-height:1.4}.hc-email-footer>div{display:grid;grid-template-columns:1fr 1.5fr}.hc-email-footer button{min-height:42px}.hc-followup-dialog{border-radius:17px!important}.hc-followup-dialog-head{padding:18px 17px 15px!important;gap:10px!important}.hc-followup-dialog-icon{width:39px!important;height:39px!important;flex-basis:39px!important}.hc-followup-dialog h2{font-size:17px!important}.hc-followup-confirm-details{margin:14px 17px 11px!important}.hc-followup-transfer-list{margin:0 17px 12px}.hc-followup-warning{margin:0 17px!important}.hc-followup-dialog-actions{padding:15px 17px 17px!important}.hc-followup-dialog-actions button{flex:1}.hc-followup-dialog-actions{display:flex;gap:8px}}
@media(prefers-reduced-motion:reduce){body>.hc-crm-modal,body>#hcFollowupConfirm{scroll-behavior:auto!important}}

/* v154: clear follow-up creation receipt, stable action state and aligned modal icons. */
#convertLiveToHck[hidden],.hc-followup-top[hidden]{display:none!important;visibility:hidden!important}
.hc-followup-dialog-head{align-items:center!important}
.hc-followup-dialog-icon{display:grid!important;place-items:center!important;align-self:center!important;box-sizing:border-box!important;padding:0!important;line-height:1!important;overflow:hidden!important}
.hc-followup-dialog-icon>i{display:block!important;margin:0!important;padding:0!important;line-height:1!important;transform:none!important;font-size:18px!important}
.hc-followup-dialog-head>div{min-width:0!important;flex:1 1 auto!important}
.hc-followup-x{display:grid!important;place-items:center!important;align-self:flex-start!important;line-height:1!important;padding:0!important}
.hc-followup-x>i{display:block!important;margin:0!important;line-height:1!important}
.hc-followup-receipt{display:block!important;margin:14px 16px 10px!important;padding:18px!important;border:1px solid #cfe7d9!important;border-radius:17px!important;background:linear-gradient(145deg,#f4fbf7 0%,#fff 68%)!important;box-shadow:0 10px 28px rgba(28,74,54,.075)!important;color:#1f3c32!important}
.hc-followup-receipt[hidden]{display:none!important}
.hc-followup-receipt-top{display:flex;align-items:center;gap:13px;min-width:0}
.hc-followup-receipt .hc-handoff-mark{width:44px;height:44px;flex:0 0 44px;border-radius:13px;background:#d9f3e5;color:#138451;font-size:19px}
.hc-followup-receipt .hc-handoff-copy{flex:1;min-width:0}
.hc-followup-receipt .hc-handoff-copy .eyebrow{font-size:9px;letter-spacing:.1em;color:#168457}
.hc-followup-receipt .hc-handoff-copy h2{margin:0;color:#1e4334;font-size:17px;font-weight:850;line-height:1.3}
.hc-followup-receipt .hc-handoff-copy p{margin:4px 0 0;color:#60786d;font-size:11px;line-height:1.5}
.hc-followup-success-pill{display:inline-flex;align-items:center;gap:6px;flex:0 0 auto;padding:7px 10px;border:1px solid #c8e8d7;border-radius:999px;background:#e8f8ef;color:#16794d;font-size:10px;font-weight:800}
.hc-followup-ticket-reference{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:15px 0 12px;padding:13px 15px;border:1px solid #dcebe2;border-radius:12px;background:#fff}
.hc-followup-ticket-reference span{color:#84958c;font-size:9px;font-weight:850;letter-spacing:.09em}
.hc-followup-ticket-reference strong{color:#263e34;font-size:16px;font-weight:850;letter-spacing:.01em;overflow-wrap:anywhere;text-align:right}
.hc-followup-receipt-status{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}
.hc-followup-receipt-status>span{display:grid;grid-template-columns:18px minmax(0,1fr);align-items:center;column-gap:7px;row-gap:3px;min-width:0;padding:10px;border:1px solid #e5eee8;border-radius:10px;background:rgba(255,255,255,.82)}
.hc-followup-receipt-status>span>i{grid-row:1/3;color:#658575;font-size:12px;text-align:center}
.hc-followup-receipt-status>span>span{min-width:0;color:#718279;font-size:9px;line-height:1.35}
.hc-followup-receipt-status>span>strong{color:#a66a28;font-size:10px;font-weight:800;line-height:1.35}
.hc-followup-receipt-status>span>strong.is-accepted{color:#16804f}
.hc-followup-receipt-footer{display:flex;align-items:center;justify-content:space-between;gap:14px;margin-top:13px;padding-top:12px;border-top:1px solid #e5eee8}
.hc-followup-receipt-footer p{display:flex;align-items:flex-start;gap:7px;min-width:0;margin:0;color:#66796f;font-size:10px;line-height:1.5}
.hc-followup-receipt-footer p i{flex:0 0 auto;margin-top:1px;color:#5d8c73}
.hc-followup-continue{display:inline-flex;align-items:center;justify-content:center;gap:9px;flex:0 0 auto;min-height:38px;padding:0 13px;border:1px solid #168052;border-radius:9px;background:#168052;color:#fff;font-size:10px;font-weight:800;cursor:pointer;box-shadow:0 4px 10px rgba(22,128,82,.14)}
.hc-followup-continue:hover{background:#116b44}
.hc-followup-continue:focus-visible{outline:3px solid rgba(22,128,82,.24);outline-offset:2px}
.hc-followup-open-warning{grid-column:1/-1;margin:4px 0 0!important;padding:8px 10px;border-radius:8px;background:#fff7e8;color:#805b1d;font-size:10px;line-height:1.45}
.hc-followup-created .hc-followup-top[hidden],.hc-followup-created #convertLiveToHck[hidden]{display:none!important}
@media(max-width:760px){.hc-followup-receipt{margin:9px!important;padding:13px!important;border-radius:14px!important}.hc-followup-receipt-top{gap:9px;align-items:flex-start}.hc-followup-receipt .hc-handoff-mark{width:36px;height:36px;flex-basis:36px;font-size:16px}.hc-followup-receipt .hc-handoff-copy h2{font-size:14px}.hc-followup-receipt .hc-handoff-copy p{font-size:10px}.hc-followup-success-pill{padding:6px 8px;font-size:9px}.hc-followup-ticket-reference{margin:11px 0 9px;padding:10px 11px}.hc-followup-ticket-reference strong{font-size:14px}.hc-followup-receipt-status{grid-template-columns:1fr;gap:6px}.hc-followup-receipt-status>span{grid-template-columns:18px minmax(0,1fr) auto;align-items:center;padding:8px 9px}.hc-followup-receipt-status>span>i{grid-row:auto}.hc-followup-receipt-status>span>strong{grid-column:3;grid-row:1}.hc-followup-receipt-footer{align-items:stretch;flex-direction:column;gap:10px}.hc-followup-receipt-footer p{font-size:10px}.hc-followup-continue{width:100%;min-height:42px}.hc-followup-dialog-head{align-items:center!important}.hc-followup-dialog-icon{width:39px!important;height:39px!important;flex-basis:39px!important}}


/* v155: follow-up receipt visibility and responsive layout correction.
   The legacy mobile selector applied display:grid to the banner itself, which
   overrode the HTML hidden state and placed each child in a narrow grid cell. */
#handoffBanner[hidden],
.layout.ticket-mode #handoffBanner[hidden],
.layout #handoffBanner[hidden]{display:none!important;visibility:hidden!important;pointer-events:none!important}
#handoffBanner:not([hidden]),
.layout.ticket-mode #handoffBanner:not([hidden]){display:block!important;visibility:visible!important}
#handoffBanner.hc-followup-receipt{box-sizing:border-box!important;width:auto!important;max-width:100%!important;min-width:0!important;grid-template-columns:none!important;grid-auto-flow:row!important;align-items:stretch!important;}
#handoffBanner .hc-followup-receipt-top{display:flex!important;flex-direction:row!important;align-items:center!important;justify-content:flex-start!important;gap:14px!important;width:100%!important;min-width:0!important}
#handoffBanner .hc-followup-copy{flex:1 1 auto!important;min-width:0!important}
#handoffBanner .hc-followup-ticket-reference{display:flex!important;flex-direction:row!important;align-items:center!important;justify-content:space-between!important;gap:12px!important;width:100%!important;min-width:0!important;box-sizing:border-box!important}
#handoffBanner .hc-followup-receipt-status{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr))!important;gap:9px!important;width:100%!important;min-width:0!important}
#handoffBanner .hc-followup-receipt-status>span{min-width:0!important;box-sizing:border-box!important}
#handoffBanner .hc-followup-receipt-footer{display:flex!important;flex-direction:row!important;align-items:center!important;justify-content:space-between!important;gap:14px!important;width:100%!important;min-width:0!important}
#handoffBanner .hc-followup-continue{flex:0 0 auto!important;white-space:normal!important}
@media(max-width:760px){
 #handoffBanner:not([hidden]),.layout.ticket-mode #handoffBanner:not([hidden]){display:block!important}
 #handoffBanner.hc-followup-receipt{margin:9px!important;padding:13px!important;width:auto!important;max-width:calc(100% - 18px)!important}
 #handoffBanner .hc-followup-receipt-top{display:grid!important;grid-template-columns:36px minmax(0,1fr)!important;grid-template-areas:"mark copy" "pill pill"!important;align-items:start!important;gap:9px!important}
 #handoffBanner .hc-handoff-mark{grid-area:mark!important}
 #handoffBanner .hc-followup-copy{grid-area:copy!important}
 #handoffBanner .hc-followup-success-pill{grid-area:pill!important;justify-self:start!important;margin-left:45px!important}
 #handoffBanner .hc-followup-ticket-reference{display:flex!important;flex-direction:column!important;align-items:flex-start!important;gap:5px!important;padding:10px 11px!important}
 #handoffBanner .hc-followup-ticket-reference strong{text-align:left!important;overflow-wrap:anywhere!important;word-break:normal!important;font-size:14px!important}
 #handoffBanner .hc-followup-receipt-status{grid-template-columns:minmax(0,1fr)!important;gap:6px!important}
 #handoffBanner .hc-followup-receipt-status>span{display:grid!important;grid-template-columns:18px minmax(0,1fr) auto!important;align-items:center!important;column-gap:8px!important}
 #handoffBanner .hc-followup-receipt-status>span>i{grid-row:auto!important}
 #handoffBanner .hc-followup-receipt-status>span>strong{grid-column:3!important;grid-row:1!important;white-space:nowrap!important}
 #handoffBanner .hc-followup-receipt-footer{display:flex!important;flex-direction:column!important;align-items:stretch!important;gap:10px!important}
 #handoffBanner .hc-followup-continue{width:100%!important;min-height:42px!important}
}

/* v187: non-overlapping ticket header and focused post-follow-up handoff view. */
.layout.ticket-mode .chathead{display:flex!important;align-items:center!important;justify-content:space-between!important;flex-wrap:wrap!important;gap:10px!important;min-width:0!important;}
.layout.ticket-mode .chathead>div:first-child{display:flex!important;align-items:center!important;flex:1 1 420px!important;flex-wrap:nowrap!important;gap:8px!important;min-width:0!important;}
.layout.ticket-mode .chathead>div:first-child .back,
.layout.ticket-mode .chathead>div:first-child #toggleInbox{position:relative!important;inset:auto!important;flex:0 0 auto!important;width:auto!important;min-width:42px!important;white-space:nowrap!important;z-index:1!important;}
.layout.ticket-mode .chathead>div:first-child strong{flex:1 1 120px!important;min-width:0!important;max-width:none!important;overflow:hidden!important;text-overflow:ellipsis!important;white-space:nowrap!important;}
.layout.ticket-mode .chathead>div:last-child{display:flex!important;align-items:center!important;justify-content:flex-end!important;flex:0 1 auto!important;flex-wrap:wrap!important;gap:7px!important;min-width:0!important;}
.hc-handoff-brief-card{display:block!important;margin:10px 16px 14px!important;padding:0!important;border:1px solid #dce4f1!important;border-radius:15px!important;background:#fff!important;box-shadow:0 8px 24px rgba(34,49,83,.06)!important;overflow:hidden!important;}
.hc-handoff-brief-card[hidden]{display:none!important;}
.hc-handoff-brief-card-head{display:flex!important;align-items:center!important;gap:11px!important;padding:13px 15px!important;border-bottom:1px solid #edf0f6!important;background:linear-gradient(110deg,#f6f7ff,#fff)!important;}
.hc-handoff-brief-card-icon{display:grid!important;place-items:center!important;flex:0 0 36px!important;width:36px!important;height:36px!important;border-radius:10px!important;background:#e9ebff!important;color:#555fc0!important;font-size:15px!important;}
.hc-handoff-brief-card-head>span:nth-child(2){display:flex!important;flex:1 1 auto!important;min-width:0!important;flex-direction:column!important;gap:3px!important;}
.hc-handoff-brief-card-head strong{color:#293750!important;font-size:13px!important;font-weight:850!important;}
.hc-handoff-brief-card-head small{color:#7c879b!important;font-size:9px!important;}
.hc-handoff-brief-card-tag{flex:0 0 auto!important;padding:5px 8px!important;border:1px solid #e1e4f7!important;border-radius:999px!important;background:#f4f5ff!important;color:#5a62b7!important;font-size:8px!important;font-weight:850!important;letter-spacing:.08em!important;}
.hc-handoff-brief-card .hc-handoff-brief-body{padding:15px!important;color:#47556c!important;font-size:12px!important;line-height:1.7!important;overflow-wrap:anywhere!important;}
.hc-followup-created #messages,.hc-followup-created #composer,.hc-followup-created #closedBanner{display:none!important;}
.hc-followup-created #handoffBanner:not([hidden]),.hc-followup-created #hckHandoffBrief:not([hidden]){display:block!important;}
.hc-followup-created #handoffBanner{margin-bottom:10px!important;}
@media(max-width:760px){
 .layout.ticket-mode .chathead{align-items:center!important;gap:7px!important;padding:7px 9px!important;}
 .layout.ticket-mode .chathead>div:first-child{flex:1 1 100%!important;gap:6px!important;}
 .layout.ticket-mode .chathead>div:first-child .back,
 .layout.ticket-mode .chathead>div:first-child #toggleInbox{width:38px!important;min-width:38px!important;height:36px!important;padding:0!important;font-size:0!important;justify-content:center!important;}
 .layout.ticket-mode .chathead>div:first-child .back i,
 .layout.ticket-mode .chathead>div:first-child #toggleInbox i{font-size:13px!important;}
 .layout.ticket-mode .chathead>div:first-child strong{font-size:11px!important;flex:1 1 90px!important;}
 .layout.ticket-mode .chathead>div:last-child{flex:1 1 100%!important;justify-content:flex-start!important;}
 .hc-handoff-brief-card{margin:9px!important;border-radius:13px!important;}
 .hc-handoff-brief-card-head{padding:11px!important;}
 .hc-handoff-brief-card .hc-handoff-brief-body{padding:12px!important;font-size:11px!important;}
}
</style>
<style id="hc-agent-header-title-modal-v156">
/* Ticket header: keep all primary actions visible at narrow viewport widths. */
.layout.ticket-mode .chathead{display:flex!important;align-items:center!important;justify-content:space-between!important;gap:12px!important;min-width:0!important;max-width:100%!important;box-sizing:border-box!important;}
.layout.ticket-mode .chathead>div:first-child{display:flex!important;align-items:center!important;flex-wrap:wrap!important;gap:7px!important;min-width:0!important;flex:1 1 0!important;}
.layout.ticket-mode .chathead>div:last-child{display:flex!important;align-items:center!important;justify-content:flex-end!important;flex:0 1 auto!important;flex-wrap:wrap!important;gap:7px!important;min-width:0!important;}
.layout.ticket-mode .chathead .btn[hidden],.layout.ticket-mode .chathead [hidden]{display:none!important;}
.layout.ticket-mode .chathead .btn{display:inline-flex!important;align-items:center!important;justify-content:center!important;gap:7px!important;min-height:36px!important;height:auto!important;max-width:100%!important;padding:8px 11px!important;border:1px solid #dce4ef!important;border-radius:9px!important;background:#fff!important;color:#40516a!important;font-size:11px!important;font-weight:750!important;line-height:1.2!important;white-space:nowrap!important;box-shadow:0 1px 2px rgba(20,35,60,.04)!important;}
.layout.ticket-mode .chathead .btn>i{display:inline-block!important;flex:0 0 auto!important;font-size:12px!important;line-height:1!important;}
.layout.ticket-mode .chathead .btn:hover{border-color:#bfcdf0!important;background:#f7f8ff!important;color:#4c49bd!important;}
.layout.ticket-mode .chathead .btn:focus-visible,.layout.ticket-mode .hc-title-edit:focus-visible{outline:3px solid rgba(86,99,220,.22)!important;outline-offset:2px!important;}
.layout.ticket-mode .chathead #toggleInbox{width:38px!important;min-width:38px!important;height:36px!important;padding:0!important;background:#f5f7fc!important;border-color:#e0e6f0!important;color:#53627c!important;}
.layout.ticket-mode .chathead #toggleInbox i{font-size:14px!important;}
.layout.ticket-mode .chathead #back{background:#f7f8fc!important;}
.layout.ticket-mode .chathead #close{background:#eaf7f0!important;border-color:#ccebd9!important;color:#16784c!important;}
.layout.ticket-mode .chathead #close:hover{background:#dcf3e6!important;border-color:#aee0c3!important;color:#11643e!important;}
.layout.ticket-mode .chathead #convertLiveToHck{background:#f0efff!important;border-color:#dcd9ff!important;color:#5148ba!important;}
.layout.ticket-mode .chathead #claim{background:#eef6ff!important;border-color:#d6e8fb!important;color:#28649c!important;}
.layout.ticket-mode .chathead #ticketTitle{min-width:0!important;max-width:min(34vw,420px)!important;overflow:hidden!important;text-overflow:ellipsis!important;white-space:nowrap!important;color:#26364b!important;font-size:13px!important;font-weight:800!important;}
.layout.ticket-mode .hc-title-edit{display:inline-grid!important;place-items:center!important;flex:0 0 34px!important;width:34px!important;min-width:34px!important;height:34px!important;margin:0!important;padding:0!important;border:1px solid #d9e1f0!important;border-radius:9px!important;background:linear-gradient(180deg,#fff,#f5f7fc)!important;color:#5967c5!important;box-shadow:0 2px 6px rgba(40,54,100,.08)!important;cursor:pointer!important;vertical-align:middle!important;}
.layout.ticket-mode .hc-title-edit>i{display:block!important;margin:0!important;font-size:13px!important;line-height:1!important;}
.layout.ticket-mode .hc-title-edit:hover{background:#eeefff!important;border-color:#bfc5f5!important;color:#403da8!important;transform:translateY(-1px);}
.layout.ticket-mode .chathead #ticketMeta{flex:1 0 100%!important;min-width:0!important;margin:0 0 0 2px!important;font-size:10px!important;line-height:1.35!important;}
/* Native title prompt replacement. */
body.hc-title-modal-open{overflow:hidden!important;}
body>.hc-title-modal{position:fixed!important;inset:0!important;z-index:100090!important;display:grid!important;place-items:center!important;padding:18px!important;overflow-y:auto!important;background:rgba(12,22,39,.62)!important;backdrop-filter:blur(7px)!important;-webkit-backdrop-filter:blur(7px)!important;}
body>.hc-title-modal[hidden]{display:none!important;}
.hc-title-modal-backdrop{position:absolute!important;inset:0!important;}
.hc-title-modal-dialog{position:relative!important;z-index:1!important;width:min(480px,100%)!important;margin:auto!important;padding:0!important;overflow:hidden!important;border:1px solid #e2e7f1!important;border-radius:18px!important;background:#fff!important;box-shadow:0 28px 90px rgba(12,22,39,.28)!important;color:#26364b!important;}
.hc-title-modal-head{display:flex!important;align-items:center!important;gap:12px!important;padding:20px 21px 17px!important;border-bottom:1px solid #edf0f5!important;}
.hc-title-modal-icon{display:grid!important;place-items:center!important;flex:0 0 42px!important;width:42px!important;height:42px!important;border:1px solid #e1e3ff!important;border-radius:13px!important;background:#f0efff!important;color:#5954c7!important;font-size:17px!important;}
.hc-title-modal-head>div{min-width:0!important;flex:1!important;}
.hc-title-modal-head small{display:block!important;margin:0 0 4px!important;color:#7771c8!important;font-size:9px!important;font-weight:850!important;letter-spacing:.12em!important;}
.hc-title-modal-head h3{margin:0!important;color:#24344a!important;font-size:17px!important;font-weight:850!important;line-height:1.3!important;}
.hc-title-modal-head p{margin:4px 0 0!important;color:#77849a!important;font-size:11px!important;line-height:1.5!important;}
.hc-title-modal-x{display:grid!important;place-items:center!important;flex:0 0 32px!important;width:32px!important;height:32px!important;padding:0!important;border:1px solid #e5e9f1!important;border-radius:9px!important;background:#fff!important;color:#748096!important;cursor:pointer!important;}
.hc-title-modal-x i{font-size:13px!important;line-height:1!important;}
.hc-title-modal-body{padding:19px 21px 17px!important;}
.hc-title-modal-body label{display:block!important;margin:0 0 7px!important;color:#526178!important;font-size:11px!important;font-weight:800!important;}
.hc-title-modal-body input{display:block!important;width:100%!important;height:44px!important;box-sizing:border-box!important;padding:0 12px!important;border:1px solid #dce3ef!important;border-radius:10px!important;background:#fbfcff!important;color:#25364c!important;font-family:inherit!important;font-size:13px!important;font-weight:600!important;line-height:1.2!important;outline:none!important;}
.hc-title-modal-body input:focus{border-color:#8f8be4!important;box-shadow:0 0 0 4px rgba(94,88,202,.12)!important;background:#fff!important;}
.hc-title-modal-meta{display:flex!important;justify-content:space-between!important;gap:10px!important;margin-top:7px!important;color:#8a95a7!important;font-size:9px!important;}
.hc-title-modal-error{margin:11px 0 0!important;padding:9px 10px!important;border:1px solid #f4d0d0!important;border-radius:8px!important;background:#fff5f5!important;color:#ad3d45!important;font-size:11px!important;line-height:1.45!important;}
.hc-title-modal-error[hidden]{display:none!important;}
.hc-title-modal-actions{display:flex!important;justify-content:flex-end!important;gap:8px!important;padding:14px 21px 18px!important;border-top:1px solid #edf0f5!important;background:#fbfcfe!important;}
.hc-title-modal-actions button{display:inline-flex!important;align-items:center!important;justify-content:center!important;gap:7px!important;min-width:104px!important;min-height:38px!important;margin:0!important;padding:8px 13px!important;border:1px solid #dfe5ef!important;border-radius:9px!important;background:#fff!important;color:#536178!important;font-size:11px!important;font-weight:800!important;cursor:pointer!important;}
.hc-title-modal-actions .hc-title-save{border-color:#554fc1!important;background:#554fc1!important;color:#fff!important;}
.hc-title-modal-actions button:disabled{opacity:.65!important;cursor:wait!important;}
@media(max-width:760px){
 .layout.ticket-mode .chathead{display:flex!important;flex-direction:column!important;align-items:stretch!important;justify-content:flex-start!important;gap:8px!important;min-height:0!important;height:auto!important;max-height:none!important;padding:9px 10px!important;overflow:visible!important;}
 .layout.ticket-mode .chathead>div:first-child{display:flex!important;align-items:center!important;justify-content:flex-start!important;flex:0 0 auto!important;flex-wrap:wrap!important;width:100%!important;gap:6px!important;min-width:0!important;}
 .layout.ticket-mode .chathead>div:last-child{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;align-items:stretch!important;justify-content:stretch!important;flex:0 0 auto!important;width:100%!important;gap:6px!important;}
 .layout.ticket-mode .chathead>div:last-child .btn{width:100%!important;min-width:0!important;min-height:36px!important;padding:8px 7px!important;font-size:10px!important;white-space:normal!important;text-align:center!important;}
 .layout.ticket-mode .chathead #convertLiveToHck{grid-column:1/-1!important;}
 .layout.ticket-mode .chathead #ticketTitle{flex:1 1 100px!important;max-width:none!important;min-width:0!important;font-size:12px!important;white-space:normal!important;display:-webkit-box!important;-webkit-box-orient:vertical!important;-webkit-line-clamp:2!important;overflow:hidden!important;overflow-wrap:anywhere!important;line-height:1.25!important;}
 .layout.ticket-mode .chathead #ticketMeta{flex:1 0 100%!important;}
 .layout.ticket-mode .chathead #toggleInbox{width:36px!important;min-width:36px!important;height:34px!important;}
 .layout.ticket-mode .chathead #back{min-height:34px!important;padding:7px 9px!important;}
 .layout.ticket-mode .hc-title-edit{width:34px!important;height:34px!important;flex-basis:34px!important;}
 .hc-title-modal-head{padding:17px 16px 14px!important;}
 .hc-title-modal-body{padding:16px!important;}
 .hc-title-modal-actions{padding:12px 16px 15px!important;}
}
@media(max-width:360px){.layout.ticket-mode .chathead>div:last-child{grid-template-columns:minmax(0,1fr)!important}.layout.ticket-mode .chathead #convertLiveToHck{grid-column:auto!important}}

/* CSS-only Agent Desk visual overhaul — v189. No markup, scripts or workflows changed. */
:root{--hc-ux-ink:#1b2940;--hc-ux-muted:#77859a;--hc-ux-line:#e5eaf2;--hc-ux-canvas:#f4f6fa;--hc-ux-brand:#5654c9;--hc-ux-brand-soft:#f0efff;--hc-ux-shadow:0 8px 26px rgba(25,39,66,.055)}
html,body{background:var(--hc-ux-canvas)!important;color:var(--hc-ux-ink)!important;font-family:Inter,"Segoe UI",Arial,sans-serif!important}
.top{height:64px!important;min-height:64px!important;padding:0 clamp(14px,2vw,28px)!important;gap:18px!important;background:#17263e!important;border-bottom:1px solid #253750!important;box-shadow:0 4px 16px rgba(15,29,51,.12)!important}
.agent-home-link{gap:10px!important;color:#f4f7fc!important;font-size:15px!important;font-weight:800!important;letter-spacing:-.2px!important}.agent-home-link>i{width:36px!important;height:36px!important;border-radius:11px!important;background:#40527d!important;color:#fff!important;box-shadow:inset 0 1px 0 #ffffff24!important}.hc-top-brand>span{border-color:#ffffff24!important;color:#b6c3d6!important;font-size:11px!important;font-weight:600!important}
.hc-top-nav{margin-left:auto!important}.hc-top-nav a{min-height:36px!important;padding:8px 12px!important;border:1px solid #ffffff24!important;border-radius:9px!important;background:#ffffff0d!important;color:#eef3fb!important;font-size:11px!important;font-weight:700!important;transition:background .16s,border-color .16s!important}.hc-top-nav a:hover{background:#ffffff19!important;border-color:#ffffff45!important}
.top .agent{gap:9px!important;color:#eaf0f8!important;font-size:11px!important}.top .agent .avatar{width:34px!important;height:34px!important;border:2px solid #ffffff2e!important;background:#435984!important;color:#fff!important}.top .agent .btn{min-height:35px!important;padding:8px 11px!important;border:1px solid #ffffff2b!important;border-radius:9px!important;background:#263b59!important;color:#f1f5fb!important;font-size:10px!important}.top .agent .btn:hover{background:#344b6d!important;border-color:#ffffff50!important}.top .agent .availability-control[aria-checked=true]{background:#155a49!important;border-color:#27856b!important;color:#e9fff7!important}
.hc-global-search{height:58px!important;min-height:58px!important;padding:8px clamp(14px,2vw,28px)!important;gap:12px!important;background:#fff!important;border-bottom:1px solid var(--hc-ux-line)!important;box-shadow:0 3px 12px rgba(25,39,66,.025)!important}.hc-global-search>i{color:#8995a8!important}.hc-global-search input{width:min(760px,72vw)!important;height:40px!important;padding:0 14px!important;border:1px solid #e1e6ef!important;border-radius:10px!important;background:#f8f9fc!important;color:#26364d!important;font-size:12px!important}.hc-global-search input:focus{border-color:#aaa8ed!important;background:#fff!important;box-shadow:0 0 0 3px #5654c91a!important}.hc-global-search button{min-height:38px!important;padding:8px 14px!important;border:1px solid var(--hc-ux-brand)!important;border-radius:9px!important;background:var(--hc-ux-brand)!important;color:#fff!important;font-size:11px!important;font-weight:750!important}.hc-global-search>span{color:#8995a8!important;font-size:10px!important}
.layout{height:calc(100dvh - 160px)!important;min-height:0!important;grid-template-columns:300px minmax(0,1fr) 330px!important;gap:0!important;background:var(--hc-ux-canvas)!important}
.layout.home-mode{grid-template-columns:300px minmax(0,1fr)!important}.layout.home-mode .details{display:none!important}.layout.ticket-mode{grid-template-columns:290px minmax(420px,1fr) 330px!important}.layout.ticket-mode.details-collapsed{grid-template-columns:290px minmax(0,1fr) 0!important}
.side{background:#fff!important;border-right:1px solid var(--hc-ux-line)!important;box-shadow:3px 0 18px rgba(25,39,66,.025)!important}.side-heading{min-height:82px!important;padding:16px 18px!important;border-bottom:1px solid #edf0f5!important}.side-heading h2{margin:5px 0 3px!important;color:#23334c!important;font-size:17px!important;font-weight:800!important;letter-spacing:-.35px!important}.side-heading p{color:#8995a8!important;font-size:10px!important}.eyebrow{color:var(--hc-ux-brand)!important;font-size:9px!important;font-weight:850!important;letter-spacing:.12em!important}.icon-btn{width:36px!important;height:36px!important;border:1px solid var(--hc-ux-line)!important;border-radius:10px!important;background:#fff!important;color:#65738a!important}.icon-btn:hover{border-color:#c9c8f2!important;background:#f8f7ff!important;color:var(--hc-ux-brand)!important}
.inbox-stats{gap:8px!important;padding:12px 13px!important}.inbox-stat{padding:10px 8px!important;border:1px solid var(--hc-ux-line)!important;border-radius:11px!important;background:#fbfcfe!important}.inbox-stat strong{color:#24344b!important;font-size:18px!important;font-weight:850!important}.inbox-stat small{color:#8793a6!important;font-size:9px!important}.tabs{gap:7px!important;padding:5px 12px 11px!important;border-bottom:1px solid var(--hc-ux-line)!important}.tab{min-height:39px!important;border:1px solid #e8ebf2!important;border-radius:9px!important;background:#f8f9fc!important;color:#69778d!important;font-size:10px!important;font-weight:750!important}.tab.active{border-color:#dcdcf8!important;background:var(--hc-ux-brand-soft)!important;color:var(--hc-ux-brand)!important;box-shadow:inset 0 2px 0 var(--hc-ux-brand)!important}.list{padding:8px 9px 16px!important;background:#fff!important;scrollbar-width:thin!important;scrollbar-color:#cbd3e0 transparent!important}.ticket{margin:4px 0!important;padding:13px 12px!important;border:1px solid transparent!important;border-bottom-color:#edf0f5!important;border-radius:11px!important;background:#fff!important;transition:background .16s,border-color .16s,box-shadow .16s!important}.ticket:hover{border-color:#e7e8f7!important;background:#fafaff!important}.ticket.sel{border-color:#dcdcfb!important;background:#f0f1ff!important;box-shadow:inset 3px 0 var(--hc-ux-brand)!important}.ticket strong{color:#2a3951!important;font-size:11px!important;font-weight:750!important}.ticket small{color:#8290a4!important;font-size:10px!important;line-height:1.45!important}.ticket .badge{padding:4px 7px!important;border-radius:20px!important;background:#f0f2f7!important;color:#66748a!important;font-size:8px!important;font-weight:750!important}
.main{min-width:0!important;background:var(--hc-ux-canvas)!important}.home-overview{padding:clamp(18px,2.2vw,30px)!important;background:var(--hc-ux-canvas)!important}.home-welcome{padding:24px 26px!important;border:1px solid #e5e8f2!important;border-radius:16px!important;background:linear-gradient(115deg,#fff 0%,#f7f7ff 100%)!important;color:#23334c!important;box-shadow:var(--hc-ux-shadow)!important}.home-welcome .eyebrow{color:var(--hc-ux-brand)!important}.home-welcome h1{margin:6px 0!important;color:#1d2c44!important;font-size:26px!important;font-weight:850!important;letter-spacing:-.7px!important}.home-welcome p{color:#748198!important;font-size:12px!important}.home-metrics{gap:11px!important;margin:15px 0 23px!important}.home-metrics article{min-height:104px!important;padding:15px!important;border:1px solid var(--hc-ux-line)!important;border-radius:13px!important;background:#fff!important;box-shadow:0 4px 15px rgba(25,39,66,.035)!important}.home-metrics article span{color:#6f7d92!important;font-size:10px!important;font-weight:750!important}.home-metrics article span i{width:28px!important;height:28px!important;display:grid!important;place-items:center!important;border-radius:9px!important;background:var(--hc-ux-brand-soft)!important;color:var(--hc-ux-brand)!important}.home-metrics article strong{color:#1d2c44!important;font-size:26px!important;font-weight:850!important}.home-metrics article small{color:#8995a8!important;font-size:10px!important}.home-list-head{margin:0 0 12px!important}.home-list-head h2{color:#26364e!important;font-size:16px!important;font-weight:800!important}.home-list-head p,.home-list-head>span{color:#8491a4!important;font-size:10px!important}.home-ticket-list{gap:10px!important}.home-ticket-card{padding:15px 16px!important;border:1px solid var(--hc-ux-line)!important;border-radius:13px!important;background:#fff!important;box-shadow:0 3px 12px rgba(25,39,66,.03)!important;transition:transform .16s,border-color .16s,box-shadow .16s!important}.home-ticket-card:hover{transform:translateY(-1px)!important;border-color:#cfd1f4!important;box-shadow:0 8px 20px rgba(25,39,66,.06)!important}.home-ticket-card strong{color:#26364e!important;font-size:12px!important}.home-ticket-card p{color:#66758b!important;font-size:11px!important;line-height:1.55!important}.home-ticket-card footer{color:#8793a6!important;font-size:10px!important}
.layout.ticket-mode .main{background:var(--hc-ux-canvas)!important}.chathead{min-height:76px!important;padding:12px 18px!important;gap:12px!important;background:#fff!important;border-bottom:1px solid var(--hc-ux-line)!important;box-shadow:0 3px 13px rgba(25,39,66,.03)!important}.chathead>div:first-child{display:flex!important;align-items:center!important;gap:7px!important;flex:1 1 0!important;min-width:0!important;flex-wrap:wrap!important}.chathead>div:last-child{display:flex!important;align-items:center!important;justify-content:flex-end!important;gap:7px!important;flex:0 1 auto!important;min-width:0!important;flex-wrap:wrap!important}.chathead .btn{min-height:36px!important;padding:8px 11px!important;border:1px solid #e1e6ef!important;border-radius:9px!important;background:#fff!important;color:#52627a!important;font-size:10px!important;font-weight:750!important;white-space:nowrap!important}.chathead .btn:hover{border-color:#c9c8f2!important;background:#f8f7ff!important;color:var(--hc-ux-brand)!important}.chathead #ticketTitle{min-width:100px!important;max-width:min(34vw,430px)!important;color:#23334c!important;font-size:14px!important;font-weight:850!important;letter-spacing:-.2px!important;overflow:hidden!important;text-overflow:ellipsis!important;white-space:nowrap!important}.chathead #back,.chathead #toggleInbox{background:#f6f8fc!important}.chathead #close{background:#eaf7f0!important;border-color:#ccebd9!important;color:#16784c!important}.chathead #convertLiveToHck{background:var(--hc-ux-brand-soft)!important;border-color:#dedcfb!important;color:#514dbd!important}.chathead #claim{background:#eef6ff!important;border-color:#d7e8fb!important;color:#28649c!important}.chathead .muted{color:#8793a6!important;font-size:10px!important}.chatbody{padding:24px clamp(16px,3vw,46px)!important;gap:15px!important;background:var(--hc-ux-canvas)!important}.msg{max-width:min(820px,88%)!important;gap:9px!important}.msg .msg-avatar{width:32px!important;height:32px!important;flex:0 0 32px!important}.msg .msg-text{padding:12px 15px!important;border:1px solid #e1e7f0!important;border-radius:15px 15px 15px 5px!important;background:#fff!important;color:#29374e!important;box-shadow:0 3px 10px rgba(25,39,66,.035)!important;font-size:12px!important;line-height:1.7!important}.msg.agent .msg-text{border-color:#d9e2ff!important;border-radius:15px 15px 5px 15px!important;background:#eaf0ff!important;color:#283b63!important}.msg.ai .msg-text{border-color:#e3ddfb!important;background:#f1efff!important}.msg.note .msg-text{border-color:#f0dfa9!important;background:#fff7e4!important}.msg.system .msg-content{border-radius:999px!important;background:#edf1f7!important;box-shadow:none!important}.compose{padding:13px 18px max(14px,env(safe-area-inset-bottom))!important;border-top:1px solid var(--hc-ux-line)!important;background:#fff!important;box-shadow:0 -4px 16px rgba(25,39,66,.025)!important}.compose textarea{min-height:78px!important;padding:12px 14px!important;border:1px solid #dfe5ef!important;border-radius:12px!important;background:#fafbfe!important;color:#26364e!important;font-size:13px!important;line-height:1.55!important}.compose textarea:focus{border-color:#aaa8ed!important;background:#fff!important;box-shadow:0 0 0 3px #5654c91a!important}.compose .btn,.compose .assist .btn{min-width:36px!important;min-height:36px!important;border:1px solid #e2e7f0!important;border-radius:9px!important;background:#fff!important;color:#65738a!important}.compose .btn:hover{border-color:#c9c8f2!important;background:#f8f7ff!important;color:var(--hc-ux-brand)!important}.compose .actions #send{min-height:42px!important;padding:10px 17px!important;border:1px solid var(--hc-ux-brand)!important;border-radius:10px!important;background:var(--hc-ux-brand)!important;color:#fff!important;font-size:11px!important;font-weight:800!important}.details{min-width:0!important;border-left:1px solid var(--hc-ux-line)!important;background:#fff!important;box-shadow:-3px 0 16px rgba(25,39,66,.02)!important;scrollbar-width:thin!important}.details .detail-title{margin:16px 15px 8px!important;color:#748198!important;font-size:9px!important;font-weight:850!important;letter-spacing:.1em!important}.details .detail-card{margin:0 12px 11px!important;padding:14px!important;border:1px solid var(--hc-ux-line)!important;border-radius:12px!important;background:#fff!important;box-shadow:0 3px 12px rgba(25,39,66,.03)!important}.details .detail-row{padding:9px 0!important;border-bottom:1px solid #f0f2f6!important;color:#4b5b72!important;font-size:10px!important}.details .btn{min-height:34px!important;border-radius:9px!important;font-size:10px!important}.details .details-mobile-head{position:sticky!important;top:0!important;z-index:2!important;padding:13px 15px!important;border-bottom:1px solid var(--hc-ux-line)!important;background:#fff!important}
.hc-handoff-brief-card,.hc-followup-receipt{margin:12px 16px!important;border:1px solid #dfe5f0!important;border-radius:14px!important;background:#fff!important;box-shadow:0 5px 18px rgba(25,39,66,.045)!important}.hc-handoff-brief-card-head{padding:14px 16px!important;border-bottom:1px solid #edf0f5!important}.hc-handoff-brief-body{padding:15px 16px!important;color:#40516a!important;font-size:12px!important;line-height:1.65!important}.hc-agent-footer{height:38px!important;min-height:38px!important;padding:0 18px!important;border-top:1px solid var(--hc-ux-line)!important;background:#fff!important;color:#8793a6!important;font-size:9px!important}
button:focus-visible,a:focus-visible,input:focus-visible,select:focus-visible,textarea:focus-visible{outline:2px solid #7774db!important;outline-offset:2px!important}
@media(max-width:1180px){.layout.ticket-mode{grid-template-columns:275px minmax(0,1fr) 0!important}.layout.ticket-mode .details{position:fixed!important;top:122px!important;right:0!important;bottom:38px!important;width:min(390px,92vw)!important;height:auto!important;max-height:none!important;z-index:72!important;transform:translateX(105%)!important;visibility:hidden!important;box-shadow:-14px 0 38px rgba(20,35,60,.15)!important}.layout.ticket-mode.details-open .details{transform:translateX(0)!important;visibility:visible!important}.layout.ticket-mode.details-open .details-scrim{display:block!important;position:fixed!important;inset:122px 0 38px!important;z-index:71!important;background:#17263e55!important}}
@media(max-width:900px){.top{gap:10px!important}.hc-top-brand>span{display:none!important}.layout.home-mode{grid-template-columns:270px minmax(0,1fr)!important}.home-metrics{grid-template-columns:repeat(2,minmax(0,1fr))!important}}
@media(max-width:760px){.top{height:58px!important;min-height:58px!important;padding:0 10px!important;gap:7px!important}.agent-home-link{font-size:12px!important;gap:7px!important}.agent-home-link>i{width:32px!important;height:32px!important}.hc-top-brand>span,.hc-top-nav{display:none!important}.top .agent{margin-left:auto!important;gap:6px!important}.top .agent>span:not(.avatar),.top .agent .btn:not(.availability-control){display:none!important}.top .agent .avatar{width:30px!important;height:30px!important}.hc-global-search{height:50px!important;min-height:50px!important;padding:6px 10px!important}.hc-global-search input{width:100%!important;height:38px!important}.hc-global-search>span{display:none!important}.layout,.layout.home-mode,.layout.ticket-mode{height:calc(100dvh - 146px)!important;display:block!important;position:relative!important}.layout.home-mode .side{position:absolute!important;inset:0 0 auto!important;height:100%!important;width:100%!important;border-right:0!important}.layout.home-mode .main{position:absolute!important;inset:0!important;display:block!important}.layout.ticket-mode .side{position:absolute!important;inset:0!important;width:100%!important;z-index:5!important}.layout.ticket-mode.open .side{display:none!important}.layout.ticket-mode .main{display:none!important}.layout.ticket-mode.open .main{display:flex!important;position:absolute!important;inset:0!important;z-index:2!important}.layout.ticket-mode.inbox-open .side{display:flex!important;position:fixed!important;top:108px!important;bottom:38px!important;left:0!important;right:auto!important;width:min(330px,90vw)!important;z-index:75!important;box-shadow:12px 0 32px #17263e24!important}.layout.ticket-mode.inbox-open #inboxScrim{display:block!important;position:fixed!important;inset:108px 0 38px!important;z-index:74!important;background:#17263e55!important}.home-overview{padding:13px!important}.home-welcome{padding:17px!important;border-radius:13px!important}.home-welcome h1{font-size:22px!important}.home-metrics{gap:8px!important;margin:10px 0 17px!important}.home-metrics article{min-height:86px!important;padding:11px!important}.home-metrics article strong{font-size:22px!important}.home-ticket-list{grid-template-columns:1fr!important}.chathead{align-items:flex-start!important;min-height:0!important;padding:9px!important;gap:8px!important}.chathead>div:first-child{display:flex!important;flex:1 1 100%!important;gap:6px!important}.chathead>div:last-child{display:flex!important;flex:1 1 100%!important;width:100%!important;justify-content:flex-start!important;gap:6px!important}.chathead #ticketTitle{max-width:calc(100vw - 24px)!important;flex:1 1 100%!important;order:3!important;font-size:13px!important}.chathead .muted{display:none!important}.chathead .btn{min-height:33px!important;padding:6px 8px!important;font-size:9px!important}.chathead #toggleInbox,.chathead #back{font-size:0!important;min-width:34px!important;width:34px!important;padding:6px!important}.chathead #toggleInbox i,.chathead #back i{font-size:12px!important}.chatbody{padding:13px 9px!important;gap:10px!important}.msg{max-width:97%!important}.msg .msg-text{padding:10px 12px!important;font-size:11px!important}.compose{max-height:46dvh!important;overflow:auto!important;padding:8px 9px max(9px,env(safe-area-inset-bottom))!important}.compose textarea{min-height:60px!important;max-height:110px!important;font-size:16px!important}.compose .actions #send{width:100%!important}.details{top:108px!important;bottom:38px!important;width:min(410px,calc(100vw - 12px))!important}.layout.ticket-mode.details-open .details-scrim{inset:108px 0 38px!important}.hc-agent-footer{padding:0 9px!important;gap:8px!important;font-size:8px!important}}
@media(max-width:380px){.home-metrics{grid-template-columns:1fr 1fr!important}.chathead .btn{font-size:8px!important;padding:6px!important}.hc-agent-footer .hc-footer-network{display:none!important}}
@media(prefers-reduced-motion:reduce){*,*::before,*::after{scroll-behavior:auto!important;animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important}}

</style>
<style id="hc-agent-chat-v0151">
/* Last in cascade: overrides v1.49 Agent Desk 27px avatars and blue-agent bubbles. */
.layout.ticket-mode .chatbody .msg.hck-admin-msg{display:grid!important;grid-template-columns:36px minmax(0,1fr)!important;align-items:start!important;gap:9px!important;width:fit-content!important;max-width:min(82%,760px)!important;align-self:flex-start!important;margin:0!important;padding:0!important;border:0!important;background:transparent!important;box-shadow:none!important}
.layout.ticket-mode .chatbody .msg.hck-admin-msg .hck-admin-msg-avatar{grid-column:1!important;grid-row:1!important;display:grid!important;place-items:center!important;width:32px!important;height:32px!important;min-width:32px!important;min-height:32px!important;margin:1px 0 0!important;border-radius:50%!important;background:#dcecff!important;color:#1764b1!important;font-size:11px!important;font-weight:850!important}
.layout.ticket-mode .chatbody .msg.hck-admin-msg .hck-admin-msg-content{grid-column:2!important;grid-row:1!important;display:flex!important;flex-direction:column!important;gap:0!important;min-width:0!important;max-width:100%!important}
.layout.ticket-mode .chatbody .msg.hck-admin-msg .hck-admin-msg-head{display:flex!important;align-items:baseline!important;gap:7px!important;flex-wrap:wrap!important;min-height:20px!important;margin:0 0 5px!important;padding:0 2px!important}
.layout.ticket-mode .chatbody .msg.hck-admin-msg .hck-admin-msg-head strong{color:#526078!important;font-size:11px!important;font-weight:800!important}
.layout.ticket-mode .chatbody .msg.hck-admin-msg .hck-role{display:inline-flex!important;padding:2px 6px!important;border-radius:5px!important;background:#f0f2f7!important;color:#8894a8!important;font-size:8px!important;font-style:normal!important;font-weight:750!important}
.layout.ticket-mode .chatbody .msg.hck-admin-msg .hck-msg-time{display:none!important}
.layout.ticket-mode .chatbody .msg.hck-admin-msg .hck-admin-msg-body{display:block!important;width:fit-content!important;max-width:100%!important;padding:10px 13px!important;border:1px solid rgba(105,128,157,.23)!important;border-radius:13px 13px 13px 4px!important;background:rgba(248,250,253,.84)!important;color:#2e3b4e!important;backdrop-filter:blur(8px) saturate(1.02)!important;-webkit-backdrop-filter:blur(8px) saturate(1.02)!important;box-shadow:0 3px 12px rgba(22,39,62,.045),inset 0 1px 0 rgba(255,255,255,.58)!important;font-size:13px!important;line-height:1.6!important;overflow-wrap:anywhere!important;white-space:normal!important}
.layout.ticket-mode .chatbody .msg.hck-admin-msg.hck-admin-msg-customer .hck-admin-msg-body{border-color:rgba(104,143,183,.25)!important;background:rgba(226,238,250,.82)!important;color:#30465f!important}.layout.ticket-mode .chatbody .msg.hck-admin-msg.hck-admin-msg-customer .hck-admin-msg-body *{color:inherit!important;-webkit-text-fill-color:currentColor!important}
.layout.ticket-mode .chatbody .msg.hck-admin-msg.hck-admin-msg-admin .hck-admin-msg-body{margin-left:auto!important;border-color:rgba(111,154,124,.25)!important;border-radius:13px 13px 4px 13px!important;background:rgba(230,242,233,.83)!important;color:#2e4b38!important}
.layout.ticket-mode .chatbody .msg.hck-admin-msg.hck-admin-msg-admin{grid-template-columns:minmax(0,1fr) 36px!important;align-self:flex-end!important}
.layout.ticket-mode .chatbody .msg.hck-admin-msg.hck-admin-msg-admin .hck-admin-msg-avatar{grid-column:2!important;background:#d9f2e1!important;color:#16713b!important}
.layout.ticket-mode .chatbody .msg.hck-admin-msg.hck-admin-msg-admin .hck-admin-msg-content{grid-column:1!important;text-align:left!important}
.layout.ticket-mode .chatbody .msg.hck-admin-msg.hck-admin-msg-admin .hck-admin-msg-head{justify-content:flex-end!important}
.layout.ticket-mode .chatbody .msg.hck-admin-msg.hck-admin-msg-admin .hck-admin-msg-body *{color:inherit!important;-webkit-text-fill-color:currentColor!important}
.layout.ticket-mode .chatbody .msg.hck-admin-msg.hck-admin-msg-internal .hck-admin-msg-body{border-color:rgba(180,151,87,.24)!important;background:rgba(250,245,229,.86)!important;color:#5d4e2b!important}
.layout.ticket-mode .chatbody .msg.hck-admin-msg.is-grouped .hck-admin-msg-head{visibility:hidden!important;height:0!important;min-height:0!important;margin:0!important;overflow:hidden!important}
.layout.ticket-mode .chatbody .msg.hck-admin-msg.is-grouped .hck-admin-msg-avatar{visibility:hidden!important}
.layout.ticket-mode .chatbody .msg.hck-admin-msg.is-grouped .hck-admin-msg-body{border-radius:8px 13px 13px 8px!important}

/* HelpCenter Agent Desk: each message keeps its own quiet timestamp, including grouped replies. */
.layout.ticket-mode #messages .msg.hck-admin-msg .hck-msg-text.msg-text{display:block!important;width:auto!important;max-width:100%!important;margin:0!important;padding:0!important;border:0!important;border-radius:0!important;background:transparent!important;color:inherit!important;box-shadow:none!important;white-space:pre-wrap!important;overflow-wrap:anywhere!important}
.layout.ticket-mode #messages .msg.hck-admin-msg .hc-message-meta-time{display:block!important;width:max-content!important;max-width:100%!important;margin:5px 0 0 auto!important;color:currentColor!important;opacity:.56!important;font-size:9px!important;font-weight:500!important;line-height:1.2!important;letter-spacing:.01em!important;text-align:right!important;white-space:nowrap!important;user-select:none!important;-webkit-user-select:none!important;-moz-user-select:none!important;-ms-user-select:none!important;pointer-events:none!important}
.layout.ticket-mode #messages .msg.hck-admin-msg .msg-attachment{max-width:min(460px,100%)!important;margin-top:8px!important;overflow:hidden!important;border:1px solid rgba(105,128,157,.18)!important;border-radius:11px!important;background:rgba(255,255,255,.22)!important}
.layout.ticket-mode #messages .msg.hck-admin-msg .hc-image-only{padding:0!important;background:transparent!important}
.layout.ticket-mode #messages .msg.hck-admin-msg .hc-image-preview-trigger{display:block!important;width:auto!important;max-width:100%!important;min-height:0!important;margin:0!important;padding:0!important;border:0!important;border-radius:10px!important;background:transparent!important;box-shadow:none!important;overflow:hidden!important;cursor:zoom-in!important}
.layout.ticket-mode #messages .msg.hck-admin-msg .hc-image-preview-trigger img{display:block!important;width:auto!important;height:auto!important;max-width:100%!important;max-height:320px!important;object-fit:contain!important;opacity:1!important;filter:none!important;mix-blend-mode:normal!important;background:transparent!important;border:0!important;border-radius:10px!important;-webkit-text-fill-color:initial!important}
.layout.ticket-mode #messages .msg.hck-admin-msg .hc-image-preview-error{display:flex!important;align-items:center!important;gap:8px!important;flex-wrap:wrap!important;padding:10px 12px!important;color:#69778b!important;font-size:11px!important}
.layout.ticket-mode #messages .msg.hck-admin-msg .hc-image-preview-error button{margin-left:auto!important;padding:5px 9px!important;border:1px solid rgba(92,116,145,.24)!important;border-radius:7px!important;background:rgba(255,255,255,.68)!important;color:#405873!important;font:inherit!important;font-size:10px!important;cursor:pointer!important}
.layout.ticket-mode .chatbody .hc-thread-time-divider[data-hc-time-gap="1"]{display:block!important;align-self:center!important;margin:12px auto 8px!important;padding:4px 11px!important;border:0!important;border-radius:999px!important;background:#eef1f6!important;color:#68778a!important;font-size:10px!important;user-select:none!important;-webkit-user-select:none!important;pointer-events:none!important}
@media(max-width:760px){.layout.ticket-mode .chatbody .msg.hck-admin-msg{max-width:96%!important}.layout.ticket-mode .chatbody{gap:8px!important}}

/* v0.1.54: keep the actual bubble visible when the generic messenger .msg-content reset is applied.
   The bubble node carries both hck-admin-msg-body and msg-content; this ID-qualified rule
   deliberately outranks the broader #messages .msg .msg-content shell rule above. */
.layout.ticket-mode #messages .msg.hck-admin-msg .hck-admin-msg-body.msg-content{display:block!important;flex:0 1 auto!important;width:fit-content!important;min-width:0!important;max-width:100%!important;margin:0!important;padding:10px 13px!important;border:1px solid rgba(105,128,157,.23)!important;border-radius:13px 13px 13px 4px!important;background:rgba(248,250,253,.91)!important;color:#2e3b4e!important;box-shadow:0 3px 12px rgba(22,39,62,.045),inset 0 1px 0 rgba(255,255,255,.58)!important;backdrop-filter:blur(8px) saturate(1.02)!important;-webkit-backdrop-filter:blur(8px) saturate(1.02)!important;font-size:13px!important;line-height:1.6!important;overflow-wrap:anywhere!important;white-space:normal!important}
.layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-customer .hck-admin-msg-body.msg-content{border-color:rgba(104,143,183,.25)!important;background:rgba(226,238,250,.91)!important;color:#30465f!important}
.layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-admin .hck-admin-msg-body.msg-content{margin-left:auto!important;border-color:rgba(111,154,124,.25)!important;border-radius:13px 13px 4px 13px!important;background:rgba(230,242,233,.91)!important;color:#2e4b38!important}
.layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-internal .hck-admin-msg-body.msg-content{border-color:rgba(180,151,87,.24)!important;border-radius:13px!important;background:rgba(250,245,229,.91)!important;color:#5d4e2b!important}
.layout.ticket-mode #messages .msg.hck-admin-msg.is-grouped .hck-admin-msg-body.msg-content{border-radius:8px 13px 13px 8px!important}

/* v0.1.55: use Agent Desk-specific bubble/text classes. These intentionally do not
   share the generic .msg-content/.msg-text classes used by the shell reset above. */
.layout.ticket-mode #messages .msg.hck-admin-msg .hc-agent-bubble{display:block!important;flex:0 1 auto!important;width:fit-content!important;min-width:0!important;max-width:100%!important;margin:0!important;padding:10px 13px!important;border:1px solid rgba(105,128,157,.23)!important;border-radius:13px 13px 13px 4px!important;background:rgba(248,250,253,.91)!important;color:#2e3b4e!important;box-shadow:0 3px 12px rgba(22,39,62,.045),inset 0 1px 0 rgba(255,255,255,.58)!important;backdrop-filter:blur(8px) saturate(1.02)!important;-webkit-backdrop-filter:blur(8px) saturate(1.02)!important;font-size:13px!important;line-height:1.6!important;overflow-wrap:anywhere!important;white-space:normal!important}
.layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-customer .hc-agent-bubble{border-color:rgba(104,143,183,.25)!important;background:rgba(226,238,250,.91)!important;color:#30465f!important}
.layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-admin .hc-agent-bubble{margin-left:auto!important;border-color:rgba(111,154,124,.25)!important;border-radius:13px 13px 4px 13px!important;background:rgba(230,242,233,.91)!important;color:#2e4b38!important}
.layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-internal .hc-agent-bubble{border-color:rgba(180,151,87,.24)!important;border-radius:13px!important;background:rgba(250,245,229,.91)!important;color:#5d4e2b!important}
.layout.ticket-mode #messages .msg.hck-admin-msg .hc-agent-message-text{display:block!important;width:auto!important;min-width:0!important;max-width:100%!important;margin:0!important;padding:0!important;border:0!important;border-radius:0!important;background:transparent!important;color:inherit!important;box-shadow:none!important;font-size:13px!important;line-height:1.6!important;white-space:pre-wrap!important;overflow-wrap:anywhere!important;word-break:break-word!important}
.layout.ticket-mode #messages .msg.hck-admin-msg.is-grouped .hc-agent-bubble{border-radius:8px 13px 13px 8px!important}
.layout.ticket-mode #messages .msg.hck-admin-msg .hc-message-unavailable{display:inline-block!important;color:#6d7889!important;font-size:11px!important;font-style:italic!important}
/* v0.1.56: mirror the HCK ticket transcript palette and hide every repeated sender header. */
.layout.ticket-mode #messages .msg.hck-admin-msg .hc-agent-bubble{display:block!important;flex:0 1 auto!important;width:fit-content!important;min-width:0!important;max-width:100%!important;margin:0!important;padding:10px 13px!important;border:1px solid #dbe3ee!important;border-radius:13px 13px 13px 4px!important;background:#fff!important;color:#28354c!important;box-shadow:0 2px 7px rgba(25,39,65,.04)!important;backdrop-filter:none!important;-webkit-backdrop-filter:none!important;font-size:13px!important;line-height:1.6!important;overflow-wrap:anywhere!important;white-space:normal!important}
.layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-customer .hc-agent-bubble{border-color:#1f6fc6!important;border-radius:13px 13px 13px 4px!important;background:#2878d0!important;color:#fff!important}
.layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-admin .hc-agent-bubble{margin-left:auto!important;border-color:#c7e9d2!important;border-radius:13px 4px 13px 13px!important;background:#e5f6eb!important;color:#174b2d!important}
.layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-internal .hc-agent-bubble{border-color:#f1dfaa!important;border-style:dashed!important;border-radius:13px!important;background:#fff9e9!important;color:#6a5421!important}
.layout.ticket-mode #messages .msg.hck-admin-msg .hc-agent-bubble *{color:inherit!important}
.layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-customer .hc-agent-bubble .hc-agent-message-text{color:#fff!important}
.layout.ticket-mode #messages .msg.hck-admin-msg .hck-admin-msg-avatar{width:32px!important;height:32px!important;min-width:32px!important;min-height:32px!important;border-radius:50%!important;background:#dcecff!important;color:#1764b1!important;font-size:11px!important}
.layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-admin .hck-admin-msg-avatar{background:#d9f2e1!important;color:#16713b!important}
.layout.ticket-mode #messages .msg.hck-admin-msg .hck-admin-msg-head{display:flex!important;align-items:center!important;gap:7px!important;margin:0 0 5px!important;min-height:20px!important;padding:0 2px!important;color:#526078!important;font-size:11px!important}
.layout.ticket-mode #messages .msg.hck-admin-msg.is-grouped > .hck-admin-msg-avatar,
.layout.ticket-mode #messages .msg.hck-admin-msg.is-grouped .hck-admin-msg-head{visibility:hidden!important;height:0!important;min-height:0!important;margin:0!important;padding:0!important;overflow:hidden!important}
.layout.ticket-mode #messages .msg.hck-admin-msg.is-grouped .hc-agent-bubble{border-top-left-radius:8px!important}
.layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-admin.is-grouped .hc-agent-bubble{border-top-left-radius:13px!important;border-top-right-radius:8px!important}
.layout.ticket-mode #messages .msg.hck-admin-msg .hck-msg-time{display:inline!important;margin-left:auto!important;color:#8b96a8!important;font-size:9px!important;white-space:nowrap!important}
.layout.ticket-mode #messages .msg.hck-admin-msg .hck-msg-time:after{content:none!important}
.layout.ticket-mode #messages .msg.hck-admin-msg .hc-message-meta-time{display:block!important;margin:4px 1px 0!important;color:rgba(255,255,255,.76)!important;font-size:9px!important;text-align:right!important;line-height:1.25!important}
.layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-admin .hc-message-meta-time{color:#758a7b!important}
.layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-internal .hc-message-meta-time{color:#96845a!important}
.layout.ticket-mode #messages .msg.hck-admin-msg .hc-agent-message-text{display:block!important;width:auto!important;min-width:0!important;max-width:100%!important;margin:0!important;padding:0!important;border:0!important;border-radius:0!important;background:transparent!important;color:inherit!important;box-shadow:none!important;font-size:13px!important;line-height:1.6!important;white-space:pre-wrap!important;overflow-wrap:anywhere!important;word-break:break-word!important}
.layout.ticket-mode #messages .msg.hck-admin-msg .hc-message-unavailable{display:inline-block!important;color:#6d7889!important;font-size:11px!important;font-style:italic!important}

</style>
<style id="hc-agent-chat-approved-design-v0157">
/* Approved Support Chat design. Presentation only: all existing AJAX, Ably,
   attachment, permission, ticket and transcript handlers remain authoritative. */
@media (min-width:1251px) {
 body .layout.ticket-mode {
  display:grid!important;
  grid-template-columns:minmax(270px,300px) minmax(0,1fr) minmax(285px,330px)!important;
  gap:12px!important;
  padding:12px!important;
  background:#f2f4f8!important;
 }
 body .layout.ticket-mode > .side,
 body .layout.ticket-mode > .main,
 body .layout.ticket-mode > .details {
  min-width:0!important;min-height:0!important;box-sizing:border-box!important;
  border:1px solid #e8ebf1!important;border-radius:15px!important;
  background:#fff!important;overflow:hidden!important;
  box-shadow:0 7px 24px rgba(37,53,82,.055)!important;
 }
 body .layout.ticket-mode > .side {border-right:1px solid #e8ebf1!important}
 body .layout.ticket-mode > .main {display:flex!important;flex-direction:column!important}
 body .layout.ticket-mode > .details {border-left:1px solid #e8ebf1!important}
 body .layout.ticket-mode .side-heading {
  min-height:76px!important;padding:15px 16px!important;
  border-bottom:1px solid #edf0f5!important;background:#fff!important;
 }
 body .layout.ticket-mode .side .inbox-stats {padding:11px 12px!important}
 body .layout.ticket-mode .side .tabs {padding:0 11px 11px!important}
 body .layout.ticket-mode .side .list {min-height:0!important;overscroll-behavior:contain!important}
 body .layout.ticket-mode .side .ticket {
  margin:4px 8px!important;padding:12px!important;border:1px solid transparent!important;
  border-bottom-color:#edf0f5!important;border-radius:10px!important;
 }
 body .layout.ticket-mode .side .ticket.sel {
  border-color:#dce6ff!important;background:#eef3ff!important;
  box-shadow:inset 3px 0 #3867e8!important;
 }
 body .layout.ticket-mode .main {background:#fff!important}
 body .layout.ticket-mode #workspace {min-height:0!important;height:100%!important;flex:1 1 auto!important}
}
body .layout.ticket-mode .chathead {
 min-height:70px!important;padding:11px 16px!important;gap:12px!important;
 border-bottom:1px solid #e9edf3!important;background:#fff!important;
 box-shadow:0 2px 9px rgba(37,53,82,.025)!important;
}
body .layout.ticket-mode .chathead #ticketTitle {
 color:#26364c!important;font-size:14px!important;font-weight:800!important;letter-spacing:-.2px!important;
}
body .layout.ticket-mode .chathead .muted {color:#8a95a5!important;font-size:10px!important}
body .layout.ticket-mode .chatbody {
 display:flex!important;flex:1 1 auto!important;flex-direction:column!important;
 min-height:0!important;overflow-y:auto!important;overflow-x:hidden!important;
 gap:11px!important;padding:20px clamp(14px,2.3vw,30px)!important;
 background-color:#f7f8fb!important;
 background-image:radial-gradient(#e8ebf1 .7px,transparent .7px)!important;
 background-size:17px 17px!important;scrollbar-width:thin!important;
 scrollbar-color:#d6dce6 transparent!important;overscroll-behavior:contain!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg {
 max-width:min(82%,720px)!important;min-width:0!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg .hck-admin-msg-avatar {
 width:30px!important;height:30px!important;min-width:30px!important;min-height:30px!important;
 background:#d68b61!important;color:#fff!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-admin .hck-admin-msg-avatar {
 background:#379b83!important;color:#fff!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg .hck-admin-msg-head {
 min-height:19px!important;margin:0 0 5px!important;padding:0 3px!important;
 color:#657185!important;font-size:10px!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg .hck-admin-msg-head strong {
 color:#4a5669!important;font-size:10px!important;font-weight:750!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg .hck-role {
 padding:2px 5px!important;border-radius:5px!important;
 background:#f0f2f6!important;color:#8791a0!important;
 font-size:8px!important;font-weight:700!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg .hck-msg-time {
 color:#9aa4b2!important;font-size:9px!important;font-weight:500!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg .hc-agent-bubble {
 display:block!important;width:fit-content!important;max-width:100%!important;
 margin:0!important;padding:10px 12px!important;
 border:1px solid #e9edf2!important;border-radius:13px 13px 13px 4px!important;
 background:#fff!important;color:#344054!important;
 box-shadow:0 2px 5px rgba(37,56,88,.035)!important;
 font-size:12px!important;line-height:1.58!important;
 overflow-wrap:anywhere!important;white-space:normal!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg .hc-agent-message-text {
 display:block!important;margin:0!important;padding:0!important;
 border:0!important;border-radius:0!important;background:transparent!important;
 color:inherit!important;box-shadow:none!important;
 font-size:12px!important;line-height:1.58!important;
 white-space:pre-wrap!important;overflow-wrap:anywhere!important;word-break:break-word!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-customer .hc-agent-bubble {
 border-color:#e9edf2!important;border-radius:13px 13px 13px 4px!important;
 background:#fff!important;color:#344054!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-admin .hc-agent-bubble {
 margin-left:auto!important;border-color:#dce7ff!important;
 border-radius:13px 13px 4px 13px!important;
 background:#e9f0ff!important;color:#253b6d!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-internal .hc-agent-bubble {
 border:1px solid #f3e2ad!important;border-radius:10px!important;
 background:#fff6df!important;color:#79570c!important;box-shadow:none!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-internal .hc-agent-message-text,
body .layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-internal .hc-agent-message-text * {
 color:#79570c!important;
}
body .layout.ticket-mode #messages .msg.hc-ai-summary-message .hc-agent-bubble,
body .layout.ticket-mode #messages .msg.ai .hc-agent-bubble {
 border-color:#e5def6!important;background:#f4f0ff!important;color:#514477!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg .hc-message-meta-time {
 display:block!important;width:max-content!important;max-width:100%!important;
 margin:5px 0 0 auto!important;color:currentColor!important;
 opacity:.54!important;font-size:9px!important;line-height:1.25!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg.is-grouped .hc-agent-bubble {
 border-radius:8px 13px 13px 8px!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-admin.is-grouped .hc-agent-bubble {
 border-radius:13px 8px 8px 13px!important;
}
body .layout.ticket-mode #messages .hc-thread-time-divider {
 align-self:center!important;margin:9px auto 5px!important;padding:4px 10px!important;
 border:1px solid #e7ebf1!important;border-radius:20px!important;
 background:#fff!important;color:#929bab!important;font-size:9px!important;
}
body .layout.ticket-mode .compose {
 min-height:0!important;max-height:32dvh!important;gap:8px!important;
 padding:10px 15px max(11px,env(safe-area-inset-bottom))!important;
 border-top:1px solid #e9edf3!important;background:#fff!important;
 box-shadow:0 -3px 12px rgba(37,53,82,.025)!important;
}
body .layout.ticket-mode #composer .hc-compose-toolbar-legacy {
 min-height:29px!important;align-items:center!important;gap:7px!important;
}
body .layout.ticket-mode #composer .hc-compose-toolbar-legacy .hc-compose-mode {
 min-height:28px!important;padding:6px 10px!important;border:1px solid #e7ebf1!important;
 border-radius:7px!important;background:#f8fafc!important;color:#7a8495!important;
 font-size:10px!important;font-weight:700!important;
}
body .layout.ticket-mode #composer .hc-compose-toolbar-legacy .hc-compose-mode.active {
 border-color:#d9e4ff!important;background:#eef3ff!important;color:#3867e8!important;
}
body .layout.ticket-mode #composer .hc-compose-toolbar-legacy .hc-compose-mode[data-compose-mode="note"].active {
 border-color:#f2dfa6!important;background:#fff6df!important;color:#946500!important;
}
body .layout.ticket-mode .compose textarea#replyText {
 min-height:65px!important;max-height:130px!important;padding:11px 13px!important;
 border:1px solid #dfe4ec!important;border-radius:10px!important;
 background:#fff!important;color:#344054!important;font-size:13px!important;
 line-height:1.55!important;resize:vertical!important;
}
body .layout.ticket-mode .compose textarea#replyText:focus {
 border-color:#b9caff!important;box-shadow:0 0 0 3px rgba(56,103,232,.09)!important;
}
body .layout.ticket-mode #composer .assist .btn,
body .layout.ticket-mode #composer .assist button {
 min-width:33px!important;min-height:33px!important;border:1px solid #e8ecf2!important;
 border-radius:8px!important;background:#fff!important;color:#778397!important;
}
body .layout.ticket-mode #composer .assist button:hover {
 border-color:#cbd8ff!important;background:#f8faff!important;color:#3867e8!important;
}
body .layout.ticket-mode #composer .hc-quick-reply-suggestions {
 display:flex!important;flex-wrap:wrap!important;align-items:center!important;
 gap:6px!important;width:100%!important;max-height:82px!important;
 padding:6px 0!important;border:0!important;background:transparent!important;
 overflow-y:auto!important;overflow-x:hidden!important;
}
body .layout.ticket-mode #composer .hc-quick-reply-suggestions[hidden] {display:none!important}
body .layout.ticket-mode #composer .hc-quick-reply-suggestion-head {
 flex:0 0 100%!important;color:#8b95a4!important;font-size:8px!important;
 letter-spacing:.07em!important;
}
body .layout.ticket-mode #composer .hc-quick-reply-chip {
 flex:0 1 auto!important;width:auto!important;min-width:0!important;max-width:100%!important;
 padding:6px 9px!important;border:1px solid #e6eaf1!important;border-radius:7px!important;
 background:#fff!important;color:#667085!important;font-size:9px!important;
}
body .layout.ticket-mode #composer .hc-quick-reply-chip:hover {
 border-color:#cbd8ff!important;background:#f8faff!important;color:#3867e8!important;
}
body .layout.ticket-mode .details {
 min-width:0!important;min-height:0!important;background:#fff!important;
 border-left:1px solid #e9edf3!important;
}
body .layout.ticket-mode .details .hc-context-heading {
 padding:16px 15px!important;border-bottom:1px solid #edf0f5!important;
}
body .layout.ticket-mode .details .hc-customer-avatar {
 width:42px!important;height:42px!important;border-radius:50%!important;
}
body .layout.ticket-mode .details .hc-right-section {
 margin:9px 10px!important;border:1px solid #e8ebf1!important;
 border-radius:10px!important;box-shadow:0 2px 7px rgba(37,53,82,.025)!important;
}
body .layout.ticket-mode .details .hc-right-section>summary {
 min-height:41px!important;padding:10px 11px!important;color:#475467!important;
 font-size:10px!important;font-weight:750!important;
}
body .layout.ticket-mode .details .hc-right-section-body {padding:0 11px 12px!important}
body .layout.ticket-mode .details .detail-card {
 padding:11px!important;border:1px solid #e8edf4!important;
 border-radius:9px!important;background:#fff!important;
}
@media(max-width:760px) {
 body .layout.ticket-mode .chathead {min-height:60px!important;padding:7px 9px!important}
 body .layout.ticket-mode .chatbody {padding:13px 9px!important;gap:9px!important}
 body .layout.ticket-mode #messages .msg.hck-admin-msg {max-width:96%!important}
 body .layout.ticket-mode #messages .msg.hck-admin-msg .hc-agent-bubble {padding:9px 10px!important;font-size:12px!important}
 body .layout.ticket-mode .compose {max-height:36dvh!important;padding:7px 8px max(8px,env(safe-area-inset-bottom))!important}
 body .layout.ticket-mode .compose textarea#replyText {min-height:49px!important;max-height:90px!important;font-size:16px!important}
}
@media(prefers-reduced-motion:reduce) {
 body .layout.ticket-mode * {scroll-behavior:auto!important;transition:none!important}
}
</style>
<style id="hc-agent-dashboard-reference-design-v0158">
/* Agent Desk visual refresh based on the supplied reference.
   Existing WordPress/AJAX/Ably renderers remain the only source of ticket data and actions. */
:root{
 --hcr-ink:#17243a;--hcr-muted:#7d899b;--hcr-border:#e5eaf1;
 --hcr-canvas:#eef2f8;--hcr-panel:#fff;--hcr-navy:#0d172b;
 --hcr-blue:#3f66df;--hcr-blue-soft:#eaf0ff;--hcr-green:#168866;
 --hcr-yellow:#fff5d8;--hcr-shadow:0 8px 28px rgba(15,29,54,.075);
 --hcr-radius:16px;
}
/* Global header */
body .top{
 background:linear-gradient(105deg,#0d172b 0%,#17294a 58%,#202d55 100%)!important;
 color:#f7f9ff!important;border:0!important;box-shadow:0 5px 22px rgba(13,23,43,.2)!important;
}
body .top:after{
 content:"";position:absolute;left:0;right:0;bottom:0;height:2px;
 background:linear-gradient(90deg,transparent,#4c7df2,#8a7cf3,#2ab68d,transparent);
 opacity:.88;pointer-events:none;
}
body .agent-home-link{color:#fff!important;font-size:15px!important;font-weight:850!important}
body .agent-home-link i{
 background:linear-gradient(135deg,#477cf0,#7767d9)!important;
 color:#fff!important;border-radius:11px!important;
 box-shadow:0 4px 14px rgba(71,124,240,.34)!important;
}
body .hc-top-brand>span{color:#a9b9d2!important;border-color:rgba(255,255,255,.15)!important}
body .hc-top-nav a{
 color:#cfdaec!important;border:1px solid rgba(255,255,255,.14)!important;
 background:rgba(255,255,255,.06)!important;border-radius:9px!important;
}
body .hc-top-nav a:hover{color:#fff!important;background:rgba(255,255,255,.13)!important;border-color:rgba(255,255,255,.24)!important}
body .hc-agent-user-name{color:#e5ebf8!important}
body .hc-connection-state{color:#aab9d0!important}
body .hc-connection-state.is-good{color:#8fe0bc!important}
body .agent .availability-control{
 border:1px solid rgba(255,255,255,.2)!important;border-radius:9px!important;
 background:rgba(255,255,255,.08)!important;color:#eaf0ff!important;
}
body .agent .availability-control[aria-checked=true]{
 border-color:rgba(68,210,156,.35)!important;background:rgba(18,143,99,.2)!important;color:#b7f4da!important;
}
body .agent .btn:not(.availability-control){
 border:1px solid rgba(255,255,255,.16)!important;border-radius:9px!important;
 background:rgba(255,255,255,.07)!important;color:#e2e9f7!important;
}
body .agent .btn:not(.availability-control):hover{background:rgba(255,255,255,.14)!important;color:#fff!important}
/* Search rail */
body .hc-global-search{
 background:#fff!important;border-bottom:1px solid var(--hcr-border)!important;
 box-shadow:0 2px 9px rgba(18,32,57,.025)!important;
}
body .hc-global-search input{
 border:1px solid #e1e6ee!important;border-radius:10px!important;
 background:#f7f9fc!important;color:#27364d!important;
}
body .hc-global-search input:focus{border-color:#9eafe9!important;box-shadow:0 0 0 3px rgba(63,102,223,.11)!important}
body .hc-global-search button{
 border:1px solid #3f66df!important;border-radius:9px!important;
 background:linear-gradient(135deg,#4778ed,#3c5fcb)!important;
 color:#fff!important;box-shadow:0 4px 10px rgba(63,102,223,.18)!important;
}
/* Canvas and panel system */
body .layout{background:var(--hcr-canvas)!important}
@media(min-width:1251px){
 body .layout.ticket-mode{
  grid-template-columns:minmax(282px,304px) minmax(0,1fr) minmax(315px,348px)!important;
  gap:12px!important;padding:12px!important;background:var(--hcr-canvas)!important;
 }
 body .layout.ticket-mode>.side,
 body .layout.ticket-mode>.main,
 body .layout.ticket-mode>.details{
  min-width:0!important;min-height:0!important;overflow:hidden!important;
  border:1px solid #e5e9f0!important;border-radius:var(--hcr-radius)!important;
  background:#fff!important;box-shadow:var(--hcr-shadow)!important;
 }
 body .layout.ticket-mode>.side{border-right:1px solid #e5e9f0!important}
 body .layout.ticket-mode>.details{border-left:1px solid #e5e9f0!important}
 body .layout.ticket-mode>.main{display:flex!important;flex-direction:column!important;background:#fff!important}
 body .layout.ticket-mode #workspace{height:100%!important;min-height:0!important;flex:1 1 auto!important}
}
body .side-heading{
 background:linear-gradient(135deg,#fff 0%,#f8faff 100%)!important;
 border-bottom:1px solid #edf0f5!important;
}
body .side-heading h2{color:#1c2a40!important;font-weight:850!important;letter-spacing:-.3px!important}
body .side-heading p{color:#8490a2!important}
body .inbox-stat{
 border:1px solid #e8edf4!important;border-radius:10px!important;background:#fbfcfe!important;
}
body .inbox-stat strong{color:#22334d!important}
body .tabs{border-bottom:1px solid #edf0f5!important}
body .tab{border-radius:8px!important;color:#68768b!important;background:transparent!important}
body .tab.active{
 border:1px solid #dce5ff!important;background:#eef3ff!important;
 color:#345fd0!important;box-shadow:inset 0 -2px #4b70dc!important;
}
body .side .ticket{
 border:1px solid transparent!important;border-bottom-color:#edf0f5!important;
 border-radius:11px!important;background:#fff!important;
}
body .side .ticket:hover{border-color:#e2e8f2!important;background:#f9fbff!important}
body .side .ticket.sel{
 border-color:#d9e3ff!important;background:#eef3ff!important;
 box-shadow:inset 3px 0 #436be0!important;
}
body .side .ticket strong{color:#26374e!important;font-weight:800!important}
body .side .ticket small{color:#7e8a9d!important;line-height:1.5!important}
body .side .ticket .badge{border-radius:20px!important}
/* Home dashboard */
body .layout.home-mode{background:var(--hcr-canvas)!important}
body .layout.home-mode .side{
 background:#fff!important;border-right:1px solid var(--hcr-border)!important;
 box-shadow:2px 0 12px rgba(17,34,62,.025)!important;
}
body .layout.home-mode .side .tabs{padding:17px 13px!important}
body .layout.home-mode .side .tab{
 min-height:43px!important;justify-content:flex-start!important;
 padding:0 12px!important;border:1px solid transparent!important;
 border-radius:10px!important;font-size:10px!important;
}
body .layout.home-mode .side .tab.active{
 border-color:#e0e7ff!important;background:#eef3ff!important;
 color:#385fc7!important;box-shadow:inset 3px 0 #456bdb!important;
}
body .layout.home-mode .main{background:var(--hcr-canvas)!important}
body .home-overview{padding:clamp(20px,2.4vw,34px)!important}
body .home-welcome{
 position:relative!important;overflow:hidden!important;
 padding:clamp(22px,2.7vw,36px)!important;border:1px solid #24365f!important;
 border-radius:17px!important;
 background:radial-gradient(circle at 86% 12%,rgba(129,150,241,.3),transparent 34%),
 linear-gradient(115deg,#142542 0%,#253c6c 58%,#405596 100%)!important;
 box-shadow:0 12px 30px rgba(25,44,86,.16)!important;
}
body .home-welcome h1{color:#fff!important;font-weight:850!important;letter-spacing:-.7px!important}
body .home-welcome p{color:#d4def1!important}
body .home-welcome .eyebrow{color:#b9cbfa!important}
body .home-metrics{gap:11px!important}
body .home-metrics article{
 border:1px solid #e5eaf2!important;border-radius:12px!important;
 background:#fff!important;box-shadow:0 5px 17px rgba(22,39,67,.04)!important;
}
body .home-metrics article strong{color:#172b49!important;font-weight:850!important}
body .home-ticket-card{
 border:1px solid #e4e9f1!important;border-radius:11px!important;
 box-shadow:0 3px 10px rgba(19,37,66,.025)!important;
}
body .home-ticket-card:hover{border-color:#cdd8fa!important;background:#fbfcff!important}
/* Conversation panel */
body .layout.ticket-mode .chathead{
 min-height:68px!important;padding:11px 17px!important;
 background:#fff!important;border-bottom:1px solid #e9edf3!important;
}
body .layout.ticket-mode .chathead #ticketTitle{
 color:#1e2e46!important;font-size:14px!important;font-weight:850!important;
}
body .layout.ticket-mode .chathead .muted{color:#8490a2!important}
body .layout.ticket-mode .chathead .btn{
 min-height:34px!important;padding:7px 10px!important;
 border:1px solid #e3e8f0!important;border-radius:9px!important;
 background:#fff!important;color:#58677e!important;font-size:10px!important;
}
body .layout.ticket-mode .chathead .btn:hover{border-color:#cad7fa!important;background:#f7f9ff!important;color:#355fc9!important}
body .layout.ticket-mode .chathead #close{
 border-color:#cce8dc!important;background:#eef9f3!important;color:#18754f!important;
}
body .layout.ticket-mode .chatbody{
 display:flex!important;flex:1 1 auto!important;flex-direction:column!important;
 min-height:0!important;overflow-y:auto!important;overflow-x:hidden!important;
 gap:10px!important;padding:20px clamp(14px,2.5vw,30px)!important;
 background-color:#f1f3f6!important;
 background-image:radial-gradient(rgba(90,107,132,.10) .65px,transparent .65px)!important;
 background-size:19px 19px!important;overscroll-behavior:contain!important;
 scrollbar-width:thin!important;scrollbar-color:#ccd4df transparent!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg{
 max-width:min(84%,760px)!important;min-width:0!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg .hck-admin-msg-avatar{
 width:32px!important;height:32px!important;min-width:32px!important;min-height:32px!important;
 border:2px solid #fff!important;border-radius:50%!important;
 background:#dbeafe!important;color:#2452a5!important;
 box-shadow:0 2px 6px rgba(25,43,75,.08)!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-admin .hck-admin-msg-avatar{
 background:#d9f4e9!important;color:#167456!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg .hck-admin-msg-head{
 min-height:18px!important;margin:0 0 5px!important;padding:0 4px!important;
 color:#69768a!important;font-size:10px!important;font-weight:700!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg .hck-admin-msg-head strong{
 color:#536178!important;font-size:10px!important;font-weight:800!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg .hck-role{
 padding:2px 6px!important;border-radius:5px!important;
 background:#e9edf4!important;color:#728097!important;font-size:8px!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg .hck-msg-time,
body .layout.ticket-mode #messages .msg.hck-admin-msg .hc-message-meta-time{
 color:#8995a6!important;font-size:9px!important;font-weight:500!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg .hc-agent-bubble{
 display:block!important;width:fit-content!important;max-width:100%!important;
 margin:0!important;padding:10px 13px!important;
 border:1px solid #e1e7ef!important;border-radius:15px 15px 15px 5px!important;
 background:#fff!important;color:#344054!important;
 box-shadow:0 2px 7px rgba(26,44,76,.045)!important;
 font-size:12px!important;line-height:1.62!important;
 overflow-wrap:anywhere!important;white-space:normal!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg .hc-agent-message-text{
 display:block!important;margin:0!important;padding:0!important;border:0!important;
 border-radius:0!important;background:transparent!important;color:inherit!important;
 box-shadow:none!important;font-size:12px!important;line-height:1.62!important;
 white-space:pre-wrap!important;overflow-wrap:anywhere!important;word-break:break-word!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-customer .hc-agent-bubble{
 border-color:#e1e7ef!important;border-radius:15px 15px 15px 5px!important;
 background:#fff!important;color:#344054!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-admin .hc-agent-bubble{
 margin-left:auto!important;border-color:#cfddff!important;
 border-radius:15px 15px 5px 15px!important;
 background:linear-gradient(135deg,#eaf0ff,#e3ecff)!important;color:#253b6d!important;
 box-shadow:0 3px 9px rgba(66,102,190,.075)!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-internal .hc-agent-bubble{
 border:1px solid #f0dfa9!important;border-radius:12px!important;
 background:#fff6df!important;color:#79570c!important;box-shadow:none!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-internal .hc-agent-message-text,
body .layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-internal .hc-agent-message-text *{color:#79570c!important}
body .layout.ticket-mode #messages .msg.hc-ai-summary-message .hc-agent-bubble,
body .layout.ticket-mode #messages .msg.ai .hc-agent-bubble{
 border-color:#d9eafa!important;background:#eaf7ff!important;color:#205b78!important;
}
body .layout.ticket-mode #messages .msg.hck-admin-msg.is-grouped .hc-agent-bubble{border-radius:8px 15px 15px 8px!important}
body .layout.ticket-mode #messages .msg.hck-admin-msg.hck-admin-msg-admin.is-grouped .hc-agent-bubble{border-radius:15px 8px 8px 15px!important}
body .layout.ticket-mode #messages .hc-thread-time-divider{
 align-self:center!important;margin:8px auto 4px!important;padding:4px 11px!important;
 border:1px solid #e4e8ef!important;border-radius:20px!important;
 background:rgba(255,255,255,.92)!important;color:#8994a4!important;font-size:9px!important;
}
body .layout.ticket-mode #messages .msg .attachment-list,
body .layout.ticket-mode #messages .msg .hc-attachment-preview,
body .layout.ticket-mode #messages .msg .msg-attachment,
body .layout.ticket-mode #messages .msg .hc-message-attachment{
 max-width:min(440px,100%)!important;margin-top:8px!important;
 border:1px solid #e1e7ef!important;border-radius:11px!important;background:#f8faff!important;
}
body .layout.ticket-mode .compose{
 min-height:0!important;max-height:32dvh!important;padding:10px 15px max(10px,env(safe-area-inset-bottom))!important;
 border-top:1px solid #e8edf3!important;background:#fff!important;
 box-shadow:0 -4px 14px rgba(23,39,67,.035)!important;
}
body .layout.ticket-mode #composer .hc-compose-toolbar-legacy{min-height:31px!important;margin-bottom:7px!important}
body .layout.ticket-mode #composer .hc-compose-toolbar-legacy .hc-compose-mode{
 min-height:29px!important;padding:6px 11px!important;border:1px solid #e5e9f0!important;
 border-radius:8px!important;background:#f8f9fc!important;color:#758195!important;
 font-size:10px!important;font-weight:750!important;
}
body .layout.ticket-mode #composer .hc-compose-toolbar-legacy .hc-compose-mode.active{
 border-color:#d8e2ff!important;background:#edf2ff!important;color:#3f66d8!important;
}
body .layout.ticket-mode #composer .hc-compose-toolbar-legacy .hc-compose-mode[data-compose-mode="note"].active{
 border-color:#f0dda5!important;background:#fff5d9!important;color:#926719!important;
}
body .layout.ticket-mode .compose textarea#replyText{
 min-height:64px!important;max-height:130px!important;padding:11px 13px!important;
 border:1px solid #dfe5ee!important;border-radius:11px!important;
 background:#fbfcfe!important;color:#344054!important;font-size:13px!important;line-height:1.55!important;
}
body .layout.ticket-mode .compose textarea#replyText:focus{
 border-color:#aebff3!important;background:#fff!important;box-shadow:0 0 0 3px rgba(63,102,223,.10)!important;
}
body .layout.ticket-mode #composer .assist .btn,
body .layout.ticket-mode #composer .assist button{
 min-width:33px!important;min-height:33px!important;border:1px solid #e7ebf2!important;
 border-radius:8px!important;background:#fff!important;color:#718096!important;
}
body .layout.ticket-mode #composer .assist button:hover{
 border-color:#ccd8fb!important;background:#f7f9ff!important;color:#3f66d8!important;
}
body .layout.ticket-mode #composer .actions #send{
 min-height:38px!important;padding:9px 16px!important;border:1px solid #3e63d4!important;
 border-radius:9px!important;background:linear-gradient(135deg,#4a78ee,#3f60ca)!important;
 color:#fff!important;font-weight:850!important;box-shadow:0 4px 10px rgba(63,102,223,.18)!important;
}
body .layout.ticket-mode #composer .hc-quick-reply-chip{
 border:1px solid #e3e8f0!important;border-radius:8px!important;background:#fff!important;
 color:#65738a!important;font-size:9px!important;
}
body .layout.ticket-mode #composer .hc-quick-reply-chip:hover{
 border-color:#cbd8fb!important;background:#f7f9ff!important;color:#3f66d8!important;
}
/* Customer context panel */
body .layout.ticket-mode .details{background:#fff!important}
body .layout.ticket-mode .details .hc-context-heading{
 padding:15px!important;border-bottom:1px solid #edf0f5!important;
 background:linear-gradient(135deg,#fff,#fafbfe)!important;
}
body .layout.ticket-mode .details .hc-customer-avatar{
 width:42px!important;height:42px!important;border:1px solid #e1e8f2!important;
 border-radius:13px!important;background:#edf2ff!important;color:#3d5db9!important;
}
body .layout.ticket-mode .details .hc-context-customer strong{color:#25354b!important;font-size:12px!important}
body .layout.ticket-mode .details .hc-context-customer small{color:#8793a5!important}
body .layout.ticket-mode .details .hc-right-section{
 margin:8px 10px!important;border:1px solid #e7ebf1!important;
 border-radius:10px!important;background:#fff!important;box-shadow:0 2px 7px rgba(24,42,73,.025)!important;
}
body .layout.ticket-mode .details .hc-right-section>summary{
 min-height:41px!important;padding:10px 11px!important;color:#48566b!important;font-size:10px!important;
}
body .layout.ticket-mode .details .hc-right-section-body{padding:0 11px 11px!important}
body .layout.ticket-mode .details .detail-card{
 padding:10px!important;border:1px solid #e8edf3!important;border-radius:9px!important;background:#fff!important;
}
body .layout.ticket-mode .details .detail-row{padding:7px 0!important}
body .layout.ticket-mode .details .hc-private-note{
 border-color:#f0dfa9!important;border-left-color:#d8a03a!important;
 border-radius:9px!important;background:#fff9e9!important;
}
@media(max-width:1120px){
 body .layout.ticket-mode .details{background:#fff!important;box-shadow:-12px 0 30px rgba(16,31,56,.13)!important}
}
@media(max-width:760px){
 body .top{background:linear-gradient(105deg,#0d172b,#1d3156)!important}
 body .layout.ticket-mode .chatbody{padding:13px 9px!important;gap:9px!important}
 body .layout.ticket-mode #messages .msg.hck-admin-msg{max-width:96%!important}
 body .layout.ticket-mode #messages .msg.hck-admin-msg .hc-agent-bubble{padding:9px 10px!important;font-size:12px!important}
 body .layout.ticket-mode .compose{max-height:37dvh!important;padding:7px 8px max(8px,env(safe-area-inset-bottom))!important}
 body .layout.ticket-mode .compose textarea#replyText{min-height:50px!important;max-height:92px!important;font-size:16px!important}
}
@media(prefers-reduced-motion:reduce){
 body .top *,body .layout.ticket-mode *{scroll-behavior:auto!important;transition:none!important}
}

/* v0.1.69: make native hidden state authoritative even for styled dashboard buttons. */
body .layout.ticket-mode .chathead button[hidden],
body .layout.ticket-mode .chathead .btn[hidden],
body .layout.ticket-mode #claim[hidden] { display:none!important; }
/* Keep the selected conversation visibly synchronized with the open transcript. */
body #tickets .ticket.sel {
 border-color:#d9e3ff!important;background:#eef3ff!important;
 box-shadow:inset 3px 0 #436be0!important;
}
body #homeTickets .home-ticket-card.is-selected {
 border-color:#d9d8fa!important;background:#f3f2ff!important;
 box-shadow:inset 3px 0 #625cf5,0 3px 12px rgba(25,39,66,.04)!important;
}
/* Align the title and customer metadata as one predictable header block. */
body .layout.ticket-mode .chathead {
 display:flex!important;align-items:center!important;justify-content:space-between!important;
 gap:10px!important;min-height:68px!important;padding:8px 14px!important;
}
body .layout.ticket-mode .chathead>div:first-child {
 display:grid!important;grid-template-columns:auto auto minmax(0,1fr) auto!important;
 grid-template-rows:auto auto!important;align-items:center!important;justify-content:start!important;
 gap:4px 7px!important;flex:1 1 auto!important;min-width:0!important;
}
body .layout.ticket-mode .chathead #ticketTitle {
 grid-column:3!important;grid-row:1!important;max-width:100%!important;min-width:0!important;
}
body .layout.ticket-mode .chathead #editTicketTitle {grid-column:4!important;grid-row:1!important}
body .layout.ticket-mode .chathead #ticketMeta {
 grid-column:1/-1!important;grid-row:2!important;min-width:0!important;
 margin:0!important;white-space:normal!important;overflow-wrap:anywhere!important;
}
body .layout.ticket-mode .chathead>div:last-child {
 display:flex!important;align-items:center!important;justify-content:flex-end!important;
 gap:6px!important;flex:0 1 auto!important;min-width:0!important;flex-wrap:wrap!important;
}
/* Compact composer: keep the reference layout, without a large footer/send row. */
body .layout.ticket-mode #composer.compose {
 min-height:0!important;max-height:26dvh!important;overflow-y:auto!important;
 padding:6px 12px max(6px,env(safe-area-inset-bottom))!important;gap:5px!important;
}
body .layout.ticket-mode #composer .hc-compose-toolbar-legacy {
 min-height:24px!important;margin:0 0 4px!important;gap:6px!important;
}
body .layout.ticket-mode #composer .hc-compose-toolbar-legacy .hc-compose-mode {
 min-height:24px!important;padding:4px 8px!important;border-radius:6px!important;
 font-size:9px!important;line-height:1.2!important;
}
body .layout.ticket-mode #composer textarea#replyText {
 min-height:44px!important;max-height:92px!important;padding:8px 10px!important;
 border-radius:8px!important;font-size:12px!important;line-height:1.4!important;
}
body .layout.ticket-mode #composer .assist {
 margin:4px 0 0!important;gap:5px!important;min-height:28px!important;
}
body .layout.ticket-mode #composer .assist .btn,
body .layout.ticket-mode #composer .assist button {
 width:28px!important;min-width:28px!important;height:28px!important;min-height:28px!important;
 padding:0!important;border-radius:7px!important;font-size:12px!important;
}
body .layout.ticket-mode #composer .hc-quick-reply-suggestions {
 max-height:60px!important;gap:5px!important;padding:3px 0!important;
}
@media(max-width:760px){
 body .layout.ticket-mode .chathead {
  min-height:0!important;padding:7px 9px!important;align-items:flex-start!important;
 }
 body .layout.ticket-mode .chathead>div:first-child {
  grid-template-columns:auto auto minmax(0,1fr) auto!important;gap:4px!important;
 }
 body .layout.ticket-mode .chathead #ticketTitle {font-size:12px!important}
 body .layout.ticket-mode .chathead>div:last-child {gap:4px!important}
 body .layout.ticket-mode #composer.compose {max-height:30dvh!important;padding:6px 8px max(6px,env(safe-area-inset-bottom))!important}
 body .layout.ticket-mode #composer textarea#replyText {min-height:44px!important;max-height:78px!important}
}
</style>

<div class="hc-title-modal" id="hcTitleEditModal" hidden role="dialog" aria-modal="true" aria-labelledby="hcTitleEditHeading" aria-describedby="hcTitleEditHelp"><div class="hc-title-modal-backdrop" data-title-modal-close></div><form class="hc-title-modal-dialog" id="hcTitleEditForm"><header class="hc-title-modal-head"><span class="hc-title-modal-icon"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i></span><div><small>CASE DETAILS</small><h3 id="hcTitleEditHeading">Edit ticket title</h3><p id="hcTitleEditHelp">Use a short, clear title that describes the customer's concern.</p></div><button type="button" class="hc-title-modal-x" data-title-modal-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></header><div class="hc-title-modal-body"><label for="hcTitleEditInput">Ticket title</label><input id="hcTitleEditInput" name="title" type="text" maxlength="180" autocomplete="off" required><div class="hc-title-modal-meta"><span>Keep the title under 180 characters.</span><span id="hcTitleEditCount">0 / 180</span></div><p class="hc-title-modal-error" id="hcTitleEditError" role="alert" hidden></p></div><footer class="hc-title-modal-actions"><button type="button" class="hc-title-cancel" data-title-modal-close>Cancel</button><button type="submit" class="hc-title-save" id="hcTitleEditSave"><i class="fa-solid fa-check" aria-hidden="true"></i> Save title</button></footer></form></div>
<div class="hc-crm-modal hc-email-modal" id="hcEmailModal" hidden role="dialog" aria-modal="true" aria-labelledby="hcEmailTitle" aria-describedby="hcEmailHelp">
  <div class="hc-crm-backdrop" data-crm-close></div>
  <section class="hc-crm-dialog hc-email-dialog" role="document">
    <header class="hc-email-head"><div class="hc-email-title-wrap"><span class="hc-email-icon"><i class="fa-regular fa-paper-plane"></i></span><div><small>CUSTOMER COMMUNICATION · FOLLOW-UP</small><h3 id="hcEmailTitle">Send a follow-up email</h3><p id="hcEmailHelp">Send a direct update to the customer without changing the ticket status.</p></div></div><button type="button" class="hc-email-close" data-crm-close aria-label="Close"><i class="fa-solid fa-xmark"></i></button></header>
    <div class="hc-email-recipient"><span class="hc-email-recipient-icon"><i class="fa-regular fa-user"></i></span><div><small>RECIPIENT</small><strong id="hcEmailRecipient">Customer email address</strong><span id="hcEmailTicketContext">Current support conversation</span></div><span class="hc-email-secure"><i class="fa-solid fa-lock"></i> Private</span></div>
    <div class="hc-email-form-body">
      <div class="hc-email-field"><label for="hcEmailSubject">Subject <span>Required</span></label><input id="hcEmailSubject" type="text" maxlength="180" placeholder="Add a clear email subject" autocomplete="off"><small class="hc-email-field-help">Keep the subject specific to the customer's request.</small></div>
      <div class="hc-email-field"><div class="hc-email-message-label"><label for="hcEmailMessage">Message <span>Required</span></label><span id="hcEmailMessageCount">0 / 5,000</span></div><div class="hc-email-templates" aria-label="Insert a message template"><span>Start with</span><button type="button" data-email-template="acknowledgement">Acknowledgement</button><button type="button" data-email-template="progress">Progress update</button><button type="button" data-email-template="details">Request details</button><button type="button" data-email-template="checkin">Resolution check-in</button></div><textarea id="hcEmailMessage" rows="8" maxlength="5000" placeholder="Write a clear, helpful update for the customer…"></textarea><small class="hc-email-field-help">A professional greeting and your agent signature will be added automatically.</small></div>
      <div class="hc-email-delivery-note"><i class="fa-solid fa-circle-info"></i><span>This is a separate follow-up email. A record is added to the internal conversation history; the customer will not see it as a chat reply.</span></div>
    </div>
    <footer class="hc-email-footer"><span><i class="fa-solid fa-shield-halved"></i> Review the recipient and message before sending.</span><div><button type="button" class="hc-email-cancel" data-crm-close>Cancel</button><button type="button" class="hc-email-send" id="sendCustomerEmail"><i class="fa-regular fa-paper-plane"></i><span>Send follow-up email</span></button></div></footer>
  </section>
</div>
<div class="hc-crm-modal" id="hcCustomerModal" hidden role="dialog" aria-modal="true" aria-labelledby="hcCustomerTitle"><div class="hc-crm-backdrop" data-crm-close></div><div class="hc-crm-dialog"><header><div><small>CUSTOMER PROFILE</small><h3 id="hcCustomerTitle">Update customer details</h3></div><button type="button" class="icon-btn" data-crm-close aria-label="Close"><i class="fa-solid fa-xmark"></i></button></header><p>These changes apply to this HelpCenter conversation record only. They do not change the customer's WordPress login.</p><label for="hcCustomerName">Customer name</label><input id="hcCustomerName" type="text" maxlength="190"><label for="hcCustomerEmail">Customer email</label><input id="hcCustomerEmail" type="email" maxlength="190"><footer><button type="button" class="btn" data-crm-close>Cancel</button><button type="button" class="primary" id="saveCustomerDetails">Save customer</button></footer></div></div>
<div class="hc-crm-modal" id="hcSideThreadModal" hidden role="dialog" aria-modal="true" aria-labelledby="hcSideThreadTitle"><div class="hc-crm-backdrop" data-crm-close></div><div class="hc-crm-dialog hc-side-thread-dialog"><header><div><small>PRIVATE AGENT THREAD</small><h3 id="hcSideThreadTitle">Side conversation</h3></div><button type="button" class="icon-btn" data-crm-close aria-label="Close"><i class="fa-solid fa-xmark"></i></button></header><div id="hcSideThreadMessages" class="hc-side-thread-messages"></div><label for="hcSideThreadReply">Reply privately</label><textarea id="hcSideThreadReply" rows="3" placeholder="Write a private message to the other agent…"></textarea><footer><button type="button" class="btn" data-crm-close>Close</button><button type="button" class="primary" id="sendSideThreadReply">Send private reply</button></footer></div></div>
        <script data-cfasync="false" src="https://cdn.ably.com/lib/ably.min-2.js"></script><script data-cfasync="false" src="<?php echo esc_url(HC_ASSETS . 'js/hc-realtime-client.js?v=' . (file_exists(HC_PATH . 'assets/js/hc-realtime-client.js') ? filemtime(HC_PATH . 'assets/js/hc-realtime-client.js') : HC_VERSION)); ?>"></script><script data-cfasync="false">const HCAG={ajax:<?php echo wp_json_encode($ajax); ?>,nonce:<?php echo wp_json_encode($nonce); ?>,hckNonce:<?php echo wp_json_encode($hck_nonce); ?>,agentName:<?php echo wp_json_encode($u->display_name?:$u->user_login); ?>,agentBase:<?php echo wp_json_encode(home_url('/support-agent/')); ?>,route:{ticket:<?php echo (int)$route_ticket; ?>,tab:<?php echo wp_json_encode($route_tab); ?>,view:<?php echo wp_json_encode($route_view); ?>},quickReplies:<?php echo wp_json_encode(self::quick_reply_templates()); ?>,maxFiles:<?php echo (int)max(1,min(3,absint(HC_Core::get_setting('hc_ai_support_max_files_per_message','3')))); ?>,currentUserId:<?php echo (int)get_current_user_id(); ?>,initialAvailable:<?php echo $initial_available?'true':'false'; ?>,alertsEnabled:<?php echo HC_Core::get_setting('hc_ai_support_notifications_enabled','1')==='1'?'true':'false'; ?>,browserAlertsEnabled:<?php echo HC_Core::get_setting('hc_ai_support_browser_notifications','1')==='1'?'true':'false'; ?>,alertSound:<?php echo wp_json_encode(HC_Core::get_setting('hc_ai_support_alert_sound','urgent')); ?>,alertVolume:<?php echo (float)max(0.2,min(1,(float)HC_Core::get_setting('hc_ai_support_alert_volume','0.9'))); ?>,alertSoundUrl:<?php echo wp_json_encode(esc_url(get_option('hc_ai_support_alert_sound_upload_url',''))); ?>,readOnlyQueues:<?php echo wp_json_encode(array(
 'helpcenter'=>!self::workspace_note_supervisor() && class_exists('HC_Agent_Team_Management') && HC_Agent_Team_Management::is_queue_excluded(get_current_user_id(),'helpcenter'),
 'hck'=>!self::workspace_note_supervisor() && class_exists('HC_Agent_Team_Management') && HC_Agent_Team_Management::is_queue_excluded(get_current_user_id(),'hck')
)); ?>};</script><script data-cfasync="false">
        (()=>{
 const $=s=>document.querySelector(s),layout=$('#layout');
 if(window.location.hash.toLowerCase()==='#hc-ai-tab-knowledge'){
  window.history.replaceState(window.history.state,document.title,window.location.pathname+window.location.search);
 }
function agentRouteUrl(options={}){
  const base=new URL(HCAG.agentBase||'/support-agent/',window.location.origin);
  if(options.ticket)return new URL('ticket/'+Number(options.ticket)+'/',base);
  if(options.view==='profile')return new URL('profile/',base);
  if(options.view==='search')return new URL('search/',base);
  if(options.tab&&options.tab!=='assigned')return new URL('queue/'+encodeURIComponent(options.tab)+'/',base);
  return base;
 }
 function setContextView(view){let map={profile:['customer','details'],previous:['previous'],ai:['ai'],attachments:['attachments'],history:['history'],notes:['notes']};document.querySelectorAll('#hcContextIcons [data-context-view]').forEach(b=>b.classList.toggle('active',b.dataset.contextView===view));document.querySelectorAll('#hcContextContent .hc-right-section').forEach(sec=>{let key=sec.dataset.contextSection;sec.hidden=!(map[view]||map.profile).includes(key);if(!sec.hidden)sec.open=true;});let box=$('#hcContextContent');if(box)box.scrollTop=0;}
 document.querySelectorAll('#hcContextIcons [data-context-view]').forEach(button=>button.addEventListener('click',()=>setContextView(button.dataset.contextView)));
 setContextView('profile');
 ['prioritySelect','ticketStatusSelect','subStatusSelect','ticketTagsInput'].forEach(id=>$('#'+id)?.addEventListener('change',()=>{if(activeSupportTicketId()||activeHck)$('#saveTicketMeta')?.click();}));
 // Keep the Support Agent brand anchor's real href: native navigation must return to /support-agent/.
 let tab='assigned',homeTab='assigned',active=0,activeLive=0,activeHck=0,activeHckOriginConverted=false,hckPreviousTimer=null,hckPreviousRequestSeq=0,liveConversationTimer=null,liveConversationBusy=false,liveConversationRefreshQueued=false,liveConversationForceFullQueued=false,after=0,aiAfter=0,afterSequence=0,aiAfterSequence=0,olderBefore=0,olderAiBefore=0,hasOlderMessages=false,hasOlderAiMessages=false,loadingOlderMessages=false,tickets=[],available=!!HCAG.initialAvailable,listLoaded=false,pollBusy=false,requestSeq=0,listRequestSeq=0,listInteractiveBusy=false,known=new Set(),poller=null,assignmentAgents=[];
  // v0.1.50 used direct listeners for these static workspace controls.
  // Keep the current design and chat renderer; restore the proven control wiring.
  document.querySelectorAll('.tabs .tab[data-tab]').forEach(button=>button.addEventListener('click',event=>{
   event.preventDefault();
   const nextTab=String(button.dataset.tab||'');
   if(!['assigned','created','closed'].includes(nextTab))return;
   document.querySelectorAll('.tabs .tab[data-tab]').forEach(item=>item.classList.toggle('active',item===button));
   tab=nextTab;homeTab=nextTab;known.clear();tickets=[];ticketSnapshots.clear();listLoaded=false;goHome();
  }));

  // Initialize CRM composer state before registering handlers that read it.
  let crmComposerMode='reply', crmCurrentTicket=null, crmPrivateNotes=[], crmSideRows=[], crmCurrentSide=0, activeHckPrivateNotes=[];
  function isAgentQueueReadOnly(product){
   const key=String(product||'helpcenter');
   return !!(HCAG.readOnlyQueues&&HCAG.readOnlyQueues[key]);
  }
  function syncAgentQueueReadOnly(){
   const product=Number(activeHck)>0?'hck':'helpcenter';
   const readOnly=isAgentQueueReadOnly(product);
   const banner=$('#hcQueueReadOnlyBanner');
   if(banner){
    banner.hidden=!readOnly;
    banner.textContent=readOnly
     ? 'Your '+(product==='hck'?'HCK Ticket':'HelpCenter')+' queue access is read-only. You can still view existing records and download their attachments, but cannot reply, send messages, add notes, claim, edit or upload new files. Ask your manager to restore queue access.'
     : '';
   }
   const selectors=[
    '#composer textarea','#composer input','#composer button','#claim','#close',
    '#assignAgent','#assignAgentSearch','#editTicketTitle','#saveTicketMeta',
    '#prioritySelect','#ticketStatusSelect','#subStatusSelect','#ticketTagsInput',
    '#editCustomer','#editCustomerInline','#composeEmail','#newSideConversation',
    '#openInternalNoteModal','#generateSummary','#convertLiveToHck',
    '#sendCustomerEmail','#saveCustomerDetails','#sendSideThreadReply',
    '#saveInternalNote','#hcTitleEditSave','#hcInternalNoteText',
    '#hcSideThreadReply','#hcEmailSubject','#hcEmailMessage',
    '#hcCustomerName','#hcCustomerEmail','#hcFollowupSubject','#hcFollowupMessage',
    '#hckPriority','#hckStatus','#hckInternalNote','#hckReplyText'
   ].join(',');
   document.querySelectorAll(selectors).forEach(node=>{
    if(readOnly){
     if(!node.disabled){node.dataset.hcQueueReadonlyForced='1';node.disabled=true;}
    }else if(node.dataset.hcQueueReadonlyForced==='1'){
     node.disabled=false;
     delete node.dataset.hcQueueReadonlyForced;
    }
   });
   document.querySelectorAll('#privateNotesList [data-note-edit],#privateNotesList [data-note-delete],#messages [data-hck-note-edit],#messages [data-hck-note-delete]').forEach(node=>{
    if(readOnly){
     if(!node.disabled){node.dataset.hcQueueReadonlyForced='1';node.disabled=true;}
    }else if(node.dataset.hcQueueReadonlyForced==='1'){
     node.disabled=false;
     delete node.dataset.hcQueueReadonlyForced;
    }
   });
   const composer=$('#composer');
   if(composer)composer.classList.toggle('is-queue-read-only',readOnly);
  }
  function applyAgentQueueReadOnlyEvent(event){
   const product=String(event&&event.product||'');
   if(!['helpcenter','hck'].includes(product))return;
   if(Number(event&&event.agent_id)!==Number(HCAG.currentUserId||0))return;
   HCAG.readOnlyQueues=HCAG.readOnlyQueues||{};
   HCAG.readOnlyQueues[product]=!!event.excluded;
   syncAgentQueueReadOnly();
  }

 window.HCAgentPushGetActiveTicket=function(){return Number(active||activeLive||0)||0;};
 let hckRealtimeConnection=null,hckRealtimeConnectPromise=null,hckRealtimeGeneration=0,hckRealtimeTicketId=0,hckRealtimeConnected=false,hckRealtimePending=0,hckMessagePollBusy=false,hckMessagePollQueued=false,hckMessagePollQueuedClientIds=new Set(),hckMessagePollTimer=null,hckAfterId=0;
 let hckAgentTypingTimer=null,hckAgentTypingLastSentAt=0,hckAgentTypingActiveTicket=0,hckCustomerTypingNode=null,hckCustomerTypingExpiry=null;
 let hckPrivateNoteSyncTimer=null;
 let hcAgentTypingTimer=null,hcAgentTypingLastSentAt=0,hcAgentTypingActiveTicket=0,hcCustomerTypingNode=null,hcCustomerTypingExpiry=null;
 let nonceRefreshPromise=null;
 const isNonceFailure=(response,raw='')=>/session expired|nonce|security token/i.test(String(response?.data?.message||''))||String(raw).trim()==='-1';
 async function refreshPortalNonces(){
  if(nonceRefreshPromise)return nonceRefreshPromise;
  nonceRefreshPromise=(async()=>{
   const form=new FormData();form.append('action','hc_agent_refresh_nonce');
   const response=await fetch(HCAG.ajax,{method:'POST',body:form,credentials:'same-origin',cache:'no-store'});
   const json=await response.json();
   if(!response.ok||!json?.success||!json.data?.nonce)throw new Error(json?.data?.message||'Your agent session has expired. Sign in again to continue.');
   HCAG.nonce=json.data.nonce;
   if(json.data.hck_nonce)HCAG.hckNonce=json.data.hck_nonce;
   return true;
  })().finally(()=>{nonceRefreshPromise=null;});
  return nonceRefreshPromise;
 }
 const post=async(action,data={},allowNonceRefresh=true)=>{
  const form=new FormData();form.append('action',action);form.append('nonce',HCAG.nonce);Object.entries(data).forEach(([k,v])=>form.append(k,v));
  const ctl=window.AbortController?new AbortController():null;
  const timeoutMs=/(?:summary)/.test(action)?120000:/(?:send|reply)/.test(action)?60000:45000;
  let timedOut=false;const timer=ctl?setTimeout(()=>{timedOut=true;ctl.abort();},timeoutMs):null;
  try{
   const response=await fetch(HCAG.ajax,{method:'POST',body:form,credentials:'same-origin',cache:'no-store',keepalive:action==='hc_agent_reply',signal:ctl?ctl.signal:undefined});
   const raw=await response.text();let json=null;try{json=JSON.parse(raw);}catch(e){}
   if(allowNonceRefresh&&isNonceFailure(json,raw)){await refreshPortalNonces();return post(action,data,false);}
   if(!response.ok){const requestError=new Error((json&&json.data&&json.data.message)||('Support server returned HTTP '+response.status+(raw?' · '+raw.slice(0,160).replace(/\s+/g,' '):'')));reportAgentRequestFailure(action,requestError);throw requestError;}
   if(!json){const requestError=new Error('Support server returned an invalid response.');reportAgentRequestFailure(action,requestError);throw requestError;}
   if(json.success===false)reportAgentApiFailure(action,json);
   return json;
  }catch(error){
   if(error&&error.name==='AbortError'&&timedOut){const timeoutError=new Error('The support server took too long to respond. Check the conversation before retrying so the same reply is not sent twice.');timeoutError.code='HC_REQUEST_TIMEOUT';reportAgentRequestFailure(action,timeoutError);throw timeoutError;}
   if(!(error&&error.code==='HC_REQUEST_TIMEOUT'))reportAgentRequestFailure(action,error);
   throw error;
  }finally{if(timer)clearTimeout(timer);}
 };
 const postHck=async(action,data={},allowNonceRefresh=true)=>{
  try{
   const form=new FormData();form.append('action',action);form.append('nonce',HCAG.hckNonce||'');Object.entries(data).forEach(([k,v])=>form.append(k,v));
   const response=await fetch(HCAG.ajax,{method:'POST',body:form,credentials:'same-origin',cache:'no-store'});
   const raw=await response.text();let json=null;try{json=JSON.parse(raw);}catch(e){}
   if(allowNonceRefresh&&isNonceFailure(json,raw)){await refreshPortalNonces();return postHck(action,data,false);}
   if(!response.ok||!json||json===-1){const requestError=new Error(json?.data?.message||'HCK request failed.');reportAgentRequestFailure(action,requestError);throw requestError;}
   if(json.success===false)reportAgentApiFailure(action,json);
   return json;
  }catch(error){reportAgentRequestFailure(action,error);throw error;}
 };
   const postFormData=async(form,nonceKind='agent',allowNonceRefresh=true,options={})=>{
   const action=String(form.get('action')||'support request');
   try{
    form.set('nonce',nonceKind==='hck'?(HCAG.hckNonce||''):(HCAG.nonce||''));
    const response=await fetch(HCAG.ajax,{method:'POST',body:form,credentials:'same-origin',cache:'no-store',keepalive:!!options.keepalive});
    const raw=await response.text();let json=null;try{json=JSON.parse(raw);}catch(e){}
    if(allowNonceRefresh&&isNonceFailure(json,raw)){await refreshPortalNonces();return postFormData(form,nonceKind,false,options);}
    if(!response.ok)throw new Error(json?.data?.message||('Support server returned HTTP '+response.status+(raw?' · '+raw.slice(0,160).replace(/\s+/g,' '):'')));
    if(!json)throw new Error('Support server returned an invalid response for '+action+'.');
    if(json.success===false)reportAgentApiFailure(action,json);
    return json;
   }catch(error){reportAgentRequestFailure(action,error);throw error;}
  };
function setAssignmentControlsEnabled(enabled){
  const ids=['assignAgent','assignAgentSearch','hcAssignmentPickerToggle','assignTicket'];
  ids.forEach(id=>{const node=document.getElementById(id);if(node)node.disabled=!enabled;});
  const panel=document.getElementById('hcAssignmentPickerPanel');
  const toggle=document.getElementById('hcAssignmentPickerToggle');
  if(!enabled&&panel)panel.hidden=true;
  if(!enabled&&toggle)toggle.setAttribute('aria-expanded','false');
 }
 function quickReplyCustomerName(){
  const raw=String($('#contextCustomerName')?.textContent||'').trim();
  return raw&&raw!=='Select a ticket'&&raw!=='—'?raw:'there';
 }
 function fillQuickReplyTemplate(message){
  const customer=quickReplyCustomerName(),agent=String(HCAG.agentName||'Support').trim();
  return String(message||'').replace(/\{\s*customer(?:[ _]name)?\s*\}/gi,customer).replace(/\{\s*agent(?:[ _]name)?\s*\}/gi,agent);
 }
 function renderQuickReplySuggestions(){
  const host=$('#hcQuickReplySuggestions'),box=$('#replyText');if(!host||!box)return;
  const query=String(box.value||'').trim(),needle=query.toLowerCase();
  host.innerHTML='';host.hidden=true;if(!needle)return;
  const words=needle.split(/\s+/).filter(Boolean);
  const suggestions=[],templates=Array.isArray(HCAG.quickReplies)?HCAG.quickReplies:[];
  templates.forEach(template=>{
   const raw=typeof template==='string'?template:String(template&&template.message||'');
   if(!raw.trim())return;
   const haystack=raw.toLowerCase();
   if(words.some(word=>word&&haystack.indexOf(word)!==-1)){
    suggestions.push({text:fillQuickReplyTemplate(raw)});
   }
  });
  if(/^good(?:\s+(?:m|mo|mor|morn|morni|morning|a|af|aft|afte|aftern|afterno|afternoon|e|ev|eve|even|eveni|evenin|evening))?$/i.test(query)){
   const greetings=[
    {text:'Good Morning, '+quickReplyCustomerName()+'.'},
    {text:'Good afternoon, '+quickReplyCustomerName()+'.'},
    {text:'Good evening, '+quickReplyCustomerName()+'.'}
   ];
   const tail=needle.replace(/^good\s*/,'').trim();
   greetings.forEach(g=>{
    const parts=g.text.toLowerCase().replace(/^good\s*/,'').split(/\s+/);
    const greetingPart=parts[0]||'';
    if(!tail||greetingPart.indexOf(tail)===0||tail.indexOf(greetingPart)===0)suggestions.push(g);
   });
  }
  const seen=new Set(),unique=suggestions.filter(item=>item.text&&!seen.has(item.text)&&(seen.add(item.text),true));
  if(!unique.length)return;
  host.innerHTML='<div class="hc-quick-reply-suggestion-head">Suggestions · '+unique.length+'</div>'+unique.map(item=>'<button type="button" class="hc-quick-reply-chip" data-quick-reply-insert="'+esc(item.text)+'"><span>'+esc(item.text)+'</span></button>').join('');
  host.hidden=false;
 }
 $('#hcQuickReplySuggestions')?.addEventListener('click',e=>{
  const button=e.target.closest('[data-quick-reply-insert]');if(!button)return;
  const text=button.getAttribute('data-quick-reply-insert')||'',box=$('#replyText');if(!box)return;
  box.value=text;box.style.height='auto';box.style.height=Math.min(box.scrollHeight,94)+'px';box.focus();renderQuickReplySuggestions();
 });

 const agentProfileModal=$('#hcAgentProfileModal');let agentProfileLoaded=false,agentProfileBusy=false,agentProfileFocus=null;
 function profileSet(id,value){let node=document.getElementById(id);if(node)node.textContent=value===null||value===undefined?'—':String(value);}
 function closeAgentProfile(){if(!agentProfileModal||agentProfileModal.hidden)return;agentProfileModal.hidden=true;document.body.classList.remove('hc-agent-profile-open');let backUrl=agentRouteUrl({ticket:Number(active||0)||0,tab:homeTab||tab});history.replaceState({ticket:Number(active||0)||0,tab:homeTab||tab},'',backUrl);if(agentProfileFocus&&agentProfileFocus.isConnected)agentProfileFocus.focus();}
  async function openAgentProfile(){if(!agentProfileModal)return;agentProfileFocus=document.activeElement;agentProfileModal.hidden=false;document.body.classList.add('hc-agent-profile-open');if(agentProfileBusy)return;agentProfileModal.querySelector('.hc-agent-profile-close')?.focus();agentProfileBusy=true;profileSet('hcAgentProfileStatus','Loading profile…');try{let r=await post('hc_agent_profile_data');if(!r.success)throw new Error(r.data?.message||'Your profile could not be loaded.');let d=r.data||{},u=d.user||{},s=d.stats||{};profileSet('hcAgentProfileStatus',u.available?'Available':'Offline');$('#hcAgentProfileStatus')?.classList.toggle('is-available',!!u.available);$('#hcAgentProfileStatus')?.classList.toggle('is-offline',!u.available);let hcActive=s.helpcenter_active,hckActive=s.hck_active,hcCap=s.helpcenter_capacity,hckCap=s.hck_capacity;profileSet('hcProfileHelpcenterActive',hcActive);profileSet('hcProfileHckActive',hckActive);profileSet('hcProfileCapacity',(hcActive===null?'—':hcActive)+' / '+(hcCap??'—'));profileSet('hcProfileCapacityCaption',hcActive===null?'HelpCenter workload unavailable':'HelpCenter conversations only');profileSet('hcProfileHckCapacity',(hckActive===null?'—':hckActive)+' / '+(hckCap??'—'));profileSet('hcProfileCompleted',Number(s.completed_helpcenter||0)+Number(s.completed_hck||0));profileSet('hcProfileReplies',s.public_replies);profileSet('hcProfileNotes',s.private_notes);profileSet('hcProfileAssignedTotal',s.total_assigned);profileSet('hcProfileAvailableToday',s.available_today||'0m');profileSet('hcProfileLastSeen',u.last_seen||'Not recorded');profileSet('hcProfileActiveFraction',(hcActive===null?'—':hcActive)+' / '+(hcCap??'—'));profileSet('hcProfileHckFraction',(hckActive===null?'—':hckActive)+' / '+(hckCap??'—'));profileSet('hcProfileHcBreakdown',(hcActive===null?'—':hcActive)+' / '+(hcCap??'—'));profileSet('hcProfileHckBreakdown',(hckActive===null?'—':hckActive)+' / '+(hckCap??'—'));let hcPct=hcActive!==null&&Number(hcCap)>0?Math.min(100,Math.round(Number(hcActive)/Number(hcCap)*100)):0,hckPct=hckActive!==null&&Number(hckCap)>0?Math.min(100,Math.round(Number(hckActive)/Number(hckCap)*100)):0;$('#hcProfileMeterFill').style.width=hcPct+'%';$('#hcProfileMeter')?.setAttribute('aria-valuenow',String(hcPct));$('#hcProfileHckMeterFill').style.width=hckPct+'%';$('#hcProfileHckMeter')?.setAttribute('aria-valuenow',String(hckPct));agentProfileLoaded=true;}catch(e){profileSet('hcAgentProfileStatus','Unable to load');profileSet('hcProfileLastSeen',e.message||'Please try again.');}finally{agentProfileBusy=false;}}
 $('#hcAgentProfileOpen')?.addEventListener('click',function(){const route=agentRouteUrl({view:'profile'});history.replaceState({view:'profile'},'',route);openAgentProfile();});
 agentProfileModal?.querySelectorAll('[data-agent-profile-close]').forEach(b=>b.addEventListener('click',closeAgentProfile));
 document.addEventListener('keydown',e=>{if(!agentProfileModal||agentProfileModal.hidden)return;if(e.key==='Escape'){e.preventDefault();closeAgentProfile();return;}if(e.key==='Tab'){let items=agentProfileModal.querySelectorAll('button:not([disabled]),a[href],input:not([disabled]),select:not([disabled]),textarea:not([disabled])'),first=items[0],last=items[items.length-1];if(e.shiftKey&&document.activeElement===first){e.preventDefault();last?.focus();}else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first?.focus();}}});
 let agentSlaTimer=null;function paintAgentSla(sla){sla=sla||{};let label=$('#agentSlaLabel'),detail=$('#agentSlaDetail'),card=$('#agentSlaCard');if(agentSlaTimer)clearInterval(agentSlaTimer);if(card)card.classList.toggle('is-overdue',!!sla.overdue);if(sla.completed){if(label)label.textContent='SLA completed';if(detail)detail.textContent=sla.detail||'Ticket has been resolved or closed.';return;}if(!sla.due_at){if(label)label.textContent=sla.label||'SLA not scheduled';if(detail)detail.textContent=sla.detail||'No SLA deadline is recorded.';return;}let dueText=String(sla.due_at),remaining=Number(sla.remaining_seconds);if(!Number.isFinite(remaining)){if(label)label.textContent=sla.label||'SLA deadline recorded';if(detail)detail.textContent=sla.detail||dueText;return;}let deadline=Date.now()+remaining*1000;function tick(){let delta=Math.floor((deadline-Date.now())/1000),abs=Math.abs(delta),days=Math.floor(abs/86400),hours=Math.floor(abs%86400/3600),mins=Math.floor(abs%3600/60),secs=abs%60,clock=(days?days+'d ':'')+String(hours).padStart(2,'0')+':'+String(mins).padStart(2,'0')+':'+String(secs).padStart(2,'0');if(label)label.textContent=delta<0?'Overdue by '+clock:'Due in '+clock;if(detail)detail.textContent=(sla.detail||'SLA deadline')+' · '+dueText+' (site time)';if(card)card.classList.toggle('is-overdue',delta<0);}tick();agentSlaTimer=setInterval(tick,1000);}
 const esc=s=>String(s||'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
 const renderMarkdown=s=>{
  // Small, safe Markdown renderer for AI summaries and AI timeline messages.
  // Escape untrusted model output before adding only the formatting tags below.
  let source=String(s||'').replace(/\r\n?/g,'\n'),codeBlocks=[];
  source=source.replace(/```([\w-]*)\n?([\s\S]*?)```/g,(m,lang,code)=>{let token='HC_CODE_BLOCK_'+codeBlocks.length+'_END';codeBlocks.push('<pre><code'+(lang?' class=\"language-'+esc(lang)+'\"':'')+'>'+esc(code.replace(/\n$/,''))+'</code></pre>');return token;});
  let lines=esc(source).split('\n'),out=[],paragraph=[],listType='';
  const inline=v=>v.replace(/`([^`]+)`/g,'<code>$1</code>').replace(/\*\*([^*]+)\*\*/g,'<strong>$1</strong>').replace(/__([^_]+)__/g,'<strong>$1</strong>').replace(/(^|[^*])\*([^*]+)\*/g,'$1<em>$2</em>').replace(/(^|[^_])_([^_]+)_/g,'$1<em>$2</em>');
  const flushParagraph=()=>{if(paragraph.length){out.push('<p>'+inline(paragraph.join(' '))+'</p>');paragraph=[];}};
  const closeList=()=>{if(listType){out.push('</'+listType+'>');listType='';}};
  for(let i=0;i<lines.length;i++){
   let line=lines[i],trim=line.trim();
   if(!trim){flushParagraph();closeList();continue;}
   let codeMatch=trim.match(/^(HC_CODE_BLOCK_\d+_END)$/);if(codeMatch){flushParagraph();closeList();out.push(trim);continue;}
   let heading=trim.match(/^(#{1,3})\s+(.+)$/);if(heading){flushParagraph();closeList();let level=heading[1].length;out.push('<h'+level+'>'+inline(heading[2])+'</h'+level+'>');continue;}
   if(/^([-*_])\1{2,}$/.test(trim)){flushParagraph();closeList();out.push('<hr>');continue;}
   let bullet=trim.match(/^[-*+]\s+(.+)$/),ordered=trim.match(/^\d+[.)]\s+(.+)$/);
   if(bullet||ordered){flushParagraph();let wanted=ordered?'ol':'ul';if(listType!==wanted){closeList();out.push('<'+wanted+'>');listType=wanted;}out.push('<li>'+inline((bullet||ordered)[1])+'</li>');continue;}
   let quote=trim.match(/^&gt;\s?(.*)$/);if(quote){flushParagraph();closeList();out.push('<blockquote>'+inline(quote[1])+'</blockquote>');continue;}
   closeList();paragraph.push(trim);
  }
  flushParagraph();closeList();
  let html=out.join('');codeBlocks.forEach((block,i)=>{html=html.replace('HC_CODE_BLOCK_'+i+'_END',block);});
  return html;
 };
 function renderAvailability(){let b=$('#availability');if(!b)return;b.setAttribute('aria-checked',available?'true':'false');b.innerHTML='<span class="availability-switch-track" aria-hidden="true"><span class="availability-switch-thumb"></span></span><span class="availability-label">'+(available?'Available':'Offline')+'</span>'; }
 function msgKey(m){let key=String(m.message_key||'');if(key)return key;let id=Number(m.id)||0;if(id>0)return 'ticket:'+id;if(m.client_message_id)return 'client:'+String(m.client_message_id);return 'msg:'+String(m.created_at||'')+':'+String(m.sender_type||'')+':'+String(m.content||'');}
 let ticketSnapshots=new Map(),activityTimelineRows=[];
 function claimCrossTabAlert(key){try{let storageKey='hc_agent_alert_'+String(key||'').replace(/[^a-z0-9:_-]/gi,'_'),now=Date.now(),prior=Number(localStorage.getItem(storageKey)||0);if(prior&&now-prior<12000)return false;localStorage.setItem(storageKey,String(now));return true;}catch(e){return true;}}
 function ensureToastHost(){let host=document.getElementById('hcAgentToastHost');if(!host){host=document.createElement('div');host.id='hcAgentToastHost';host.className='hc-agent-toast-host';host.setAttribute('aria-live','polite');host.setAttribute('aria-atomic','false');document.body.appendChild(host);}return host;}
 const hcAgentToastDedupe=new Map();
 function agentDiagnosticText(values){
  return (Array.isArray(values)?values:[values]).map(value=>{
   if(value instanceof Error)return value.message||value.name||'Unexpected error';
   if(value&&typeof value==='object'){
    const candidate=value.message||value.error?.message||value.data?.message||value.reason?.message||value.code||value.name;
    if(candidate)return String(candidate);
    try{return JSON.stringify(value);}catch(e){return '[Diagnostic details unavailable]';}
   }
   return String(value??'');
  }).filter(Boolean).join(' · ').replace(/\s+/g,' ').slice(0,420);
 }
 function showAgentSystemToast(level,title,detail,dedupeKey){
  level=['success','info','warning','error'].includes(String(level))?String(level):'info';
  const message=String(detail||'').trim(),key=String(dedupeKey||level+':'+title+':'+message).slice(0,500),now=Date.now();
  const prior=hcAgentToastDedupe.get(key);if(prior&&now-prior<10000)return;
  hcAgentToastDedupe.set(key,now);
  if(hcAgentToastDedupe.size>100){for(const [k,v] of hcAgentToastDedupe){if(now-v>30000)hcAgentToastDedupe.delete(k);}if(hcAgentToastDedupe.size>100)hcAgentToastDedupe.delete(hcAgentToastDedupe.keys().next().value);}
  const host=ensureToastHost();while(host.children.length>=5)host.firstElementChild?.remove();
  const node=document.createElement('div');node.className='hc-agent-toast hc-agent-system-toast is-'+level;node.setAttribute('role',level==='error'?'alert':'status');
  const icon=document.createElement('span');icon.className='toast-icon';
  const iconName={success:'fa-circle-check',info:'fa-circle-info',warning:'fa-triangle-exclamation',error:'fa-circle-exclamation'}[level];
  icon.innerHTML='<i class="fa-solid '+iconName+'" aria-hidden="true"></i>';
  const copy=document.createElement('div');copy.className='hc-agent-toast-copy';
  const heading=document.createElement('strong');heading.textContent=String(title||({success:'Completed',info:'Information',warning:'Warning',error:'Action failed'}[level]));
  const body=document.createElement('small');body.textContent=message||'Please review this notification.';
  copy.append(heading,body);
  const close=document.createElement('button');close.type='button';close.setAttribute('aria-label','Dismiss notification');close.textContent='×';
  node.append(icon,copy,close);host.appendChild(node);
  const timer=window.setTimeout(()=>{if(node.isConnected)node.remove();},level==='error'?15000:(level==='warning'?12000:(level==='success'?5500:8000)));
  close.addEventListener('click',()=>{window.clearTimeout(timer);node.remove();});
 }
 function reportAgentRequestFailure(action,error){
  const name=String(action||'Support request').replace(/^hc_agent_/,'HelpCenter ').replace(/^hck_/,'HCK ').replace(/_/g,' ').replace(/\s+/g,' ').trim();
  const detail=agentDiagnosticText(error||'The server did not complete the request.');
  showAgentSystemToast('error',name+' failed',detail,'request:'+String(action)+':'+detail);
 }
 function reportAgentApiFailure(action,payload){
  const detail=agentDiagnosticText(payload?.data?.message||payload?.message||'The request was rejected by the support server.');
  showAgentSystemToast('error',String(action||'Support action').replace(/^hc_agent_/,'HelpCenter ').replace(/^hck_/,'HCK ').replace(/_/g,' ')+' failed',detail,'api:'+String(action)+':'+detail);
 }
 function installAgentDiagnosticToasts(){
  if(window.__hcAgentToastDiagnosticsInstalled)return;window.__hcAgentToastDiagnosticsInstalled=true;
  if(window.console){['warn','error'].forEach(level=>{const original=typeof console[level]==='function'?console[level].bind(console):function(){};console[level]=function(){const args=Array.from(arguments);original.apply(console,args);const message=agentDiagnosticText(args);if(message)showAgentSystemToast(level==='error'?'error':'warning',level==='error'?'Dashboard error':'Dashboard warning',message,'console:'+level+':'+message);};});}
  window.addEventListener('error',event=>{if(event&&event.target&&event.target!==window)return;const detail=event?.message||event?.error?.message||'An uncaught JavaScript error occurred.';const location=event?.filename?(' · '+String(event.filename).split('/').pop()+':'+(event.lineno||0)):'';showAgentSystemToast('error','Dashboard script error',String(detail)+location,'window-error:'+String(detail)+location);});
  window.addEventListener('unhandledrejection',event=>{const detail=agentDiagnosticText(event?.reason||'An asynchronous dashboard action failed without a handler.');showAgentSystemToast('error','Dashboard async error',detail,'unhandled-rejection:'+detail);});
  window.addEventListener('offline',()=>showAgentSystemToast('warning','Connection lost','The dashboard cannot reach the server. Replies, uploads and live updates may fail until the connection returns.','network:offline'));
  window.addEventListener('online',()=>showAgentSystemToast('success','Connection restored','The dashboard is online again.','network:online'));
 }
 installAgentDiagnosticToasts();
 let storedAgentVolume=null;try{storedAgentVolume=localStorage.getItem('hc_agent_alert_volume_'+String(HCAG.currentUserId||'agent'))}catch(e){}
 let agentAlertPrefs={sound:HCAG.alertSound||'urgent',volume:storedAgentVolume!==null?Math.max(0,Math.min(1,Number(storedAgentVolume))):Number(HCAG.alertVolume)||0.9},agentAlertsEnabled=HCAG.alertsEnabled!==false,browserAlertsEnabled=HCAG.browserAlertsEnabled!==false;
 let agentAlertContext=null,agentAlertUnlocked=false,agentAlertMuted=false,agentPromptDismissKey='hc_agent_prompt_dismissed';try{agentAlertMuted=localStorage.getItem('hc_agent_alert_muted_'+String(HCAG.currentUserId||'agent'))==='1'}catch(e){}
 function playAgentAlert(name,preview){if(!agentAlertsEnabled||(!preview&&agentAlertMuted)||!agentAlertUnlocked||agentAlertPrefs.volume<=0)return;if(name==='custom'&&HCAG.alertSoundUrl){try{let audio=new Audio(HCAG.alertSoundUrl);audio.volume=Math.max(0,Math.min(1,Number(agentAlertPrefs.volume)||0));audio.preload='auto';audio.play().catch(e=>console.warn('[HelpCenter alerts] Custom sound could not play',e));return;}catch(e){console.warn('[HelpCenter alerts] Custom sound unavailable',e)}}try{let C=window.AudioContext||window.webkitAudioContext;if(!C)return;if(!agentAlertContext)agentAlertContext=new C();let c=agentAlertContext;if(c.state==='suspended')c.resume();let patterns={chime:[880,1174,1568],bell:[660,990,1320,990],urgent:[1046,1318,1568,1318,1046],soft:[523,659,784],digital:[784,784,1174,784],classic:[988,784,988,784,1318]};let notes=patterns[name]||patterns.chime,base=c.currentTime;notes.forEach((hz,i)=>{let o=c.createOscillator(),g=c.createGain(),start=base+i*.16,duration=.22;o.type=name==='digital'?'square':'sine';o.frequency.setValueAtTime(hz,start);g.gain.setValueAtTime(.0001,start);g.gain.exponentialRampToValueAtTime(Math.max(.01,Math.min(1,Number(agentAlertPrefs.volume)||.8))*.85,start+.018);g.gain.exponentialRampToValueAtTime(.0001,start+duration);o.connect(g);g.connect(c.destination);o.start(start);o.stop(start+duration+.02)});}catch(e){console.warn('[HelpCenter alerts] Audio unavailable',e)}}
 window.addEventListener('hc-agent-announcement-received',function(){playAgentAlert(HCAG.alertSound||'urgent');});
 function unlockAgentAlerts(){agentAlertUnlocked=true;try{let C=window.AudioContext||window.webkitAudioContext;if(C&&!agentAlertContext)agentAlertContext=new C();if(agentAlertContext&&agentAlertContext.state==='suspended')agentAlertContext.resume()}catch(e){}}
 function ensureAgentAlertSettings(){try{if(document.getElementById('hcAgentAlertSettings'))return;let header=document.querySelector('header .agent')||document.querySelector('.agent');if(!header)return;let host=document.createElement('div');host.className='hc-agent-alert-control';let toggle=document.createElement('button');toggle.id='hcAgentAlertToggle';toggle.type='button';toggle.setAttribute('aria-label','Open notification settings');toggle.title='Notification settings';toggle.innerHTML='<i class=\"fa-solid fa-bell\" aria-hidden=\"true\"></i><span class=\"hc-alert-visually-hidden\">Alerts</span>';toggle.setAttribute('aria-haspopup','dialog');toggle.setAttribute('aria-expanded','false');toggle.setAttribute('aria-controls','hcAgentAlertSettings');host.appendChild(toggle);let wrap=document.createElement('section');wrap.id='hcAgentAlertSettings';wrap.hidden=true;wrap.setAttribute('role','dialog');wrap.setAttribute('aria-label','Notification preferences');wrap.innerHTML='<strong style="display:block;font-size:14px;margin-bottom:5px">Notification preferences</strong><p id="hcAgentAlertStatus" style="margin:0 0 10px;color:#68758a;font-size:10px"></p><label style="display:flex;align-items:center;justify-content:space-between;gap:10px;font-size:11px;font-weight:700;margin:10px 0"><span>Sound alerts</span><input type="checkbox" id="hcAgentSoundEnabled"></label><p class="hc-agent-admin-sound-note">The notification sound is selected by your administrator.</p><label class="hc-alert-volume"><span style="font-size:10px;font-weight:700">Volume</span><input type="range" id="hcAgentAlertVolume" min="0" max="1" step="0.05"><output id="hcAgentAlertVolumeValue" style="min-width:34px;text-align:right;font-size:10px"></output></label><div class="hc-alert-actions"><button type="button" class="primary" id="hcAgentTestAlert"><i class="fa-solid fa-volume-high"></i> Test ticket sound</button><button type="button" id="hcAgentEnableAlerts" data-hc-enable-push><i class="fa-regular fa-bell"></i> Browser notifications</button><button type="button" id="hcAgentCloseAlerts" aria-label="Close">Close</button></div>';host.appendChild(wrap);let alertAnchor=header.querySelector('button[onclick*="logout"],button:last-child');while(alertAnchor&&alertAnchor.parentNode!==header)alertAnchor=alertAnchor.parentNode;if(alertAnchor)header.insertBefore(host,alertAnchor);else header.appendChild(host);function moveFloatingAlertsWidget(){document.querySelectorAll('button,a,[role="button"],[onclick]').forEach(el=>{if(el.id==='hcAgentAlertToggle'||el.closest('#hcAgentAlertSettings')||el.classList.contains('hc-alerts-moved-to-header'))return;let label=String(el.innerText||el.textContent||'').replace(/\s+/g,' ').trim();if(!/^(?:🔔\s*)?Alerts$/i.test(label))return;let cs=window.getComputedStyle(el);if(cs.position!=='fixed')return;el.classList.add('hc-alerts-moved-to-header');['position','right','left','top','bottom','inset','z-index','transform','margin','box-shadow'].forEach(prop=>el.style.removeProperty(prop));el.style.setProperty('position','static','important');el.style.setProperty('inset','auto','important');el.style.setProperty('margin','0 6px 0 0','important');el.style.setProperty('z-index','auto','important');let alertTarget=host.parentNode;if(alertTarget&&alertTarget.isConnected&&!el.contains(host)&&!host.contains(el))alertTarget.insertBefore(el,host);});}if(!moveFloatingAlertsWidget()&&!window.__hcAlertWidgetObserver&&document.body){let alertObserver=new MutationObserver(()=>{if(moveFloatingAlertsWidget()){alertObserver.disconnect();window.__hcAlertWidgetObserver=null;}});window.__hcAlertWidgetObserver=alertObserver;alertObserver.observe(document.body,{childList:true,subtree:true});window.setTimeout(()=>{if(window.__hcAlertWidgetObserver===alertObserver){alertObserver.disconnect();window.__hcAlertWidgetObserver=null;}},8000);}let status=wrap.querySelector('#hcAgentAlertStatus'),soundToggle=wrap.querySelector('#hcAgentSoundEnabled'),volume=wrap.querySelector('#hcAgentAlertVolume'),volumeOut=wrap.querySelector('#hcAgentAlertVolumeValue'),testSound=wrap.querySelector('#hcAgentTestAlert');soundToggle.checked=!agentAlertMuted;volume.value=String(agentAlertPrefs.volume);volumeOut.value=Math.round(agentAlertPrefs.volume*100)+'%';function update(){if(!agentAlertsEnabled){status.textContent='Sound alerts are disabled by the site administrator. Browser notifications remain separately controlled.';soundToggle.disabled=true;volume.disabled=true;testSound.disabled=true;testSound.title='Sound alerts are disabled by the site administrator';return}soundToggle.disabled=false;volume.disabled=false;testSound.disabled=false;testSound.title='Preview the selected ticket sound';status.textContent=agentAlertMuted?'Sound alerts are muted for this agent. You can still preview the administrator-selected sound.':'Your administrator selects the sound. You can mute alerts and adjust this browser volume.';}toggle.addEventListener('click',()=>{wrap.hidden=!wrap.hidden;toggle.setAttribute('aria-expanded',wrap.hidden?'false':'true');update();if(!wrap.hidden)window.setTimeout(()=>soundToggle.focus(),0)});document.addEventListener('click',e=>{if(!host.contains(e.target)&&!wrap.hidden){wrap.hidden=true;toggle.setAttribute('aria-expanded','false')}});document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!wrap.hidden){wrap.hidden=true;toggle.setAttribute('aria-expanded','false');toggle.focus()}});soundToggle.addEventListener('change',()=>{agentAlertMuted=!soundToggle.checked;try{localStorage.setItem('hc_agent_alert_muted_'+String(HCAG.currentUserId||'agent'),agentAlertMuted?'1':'0')}catch(e){}update()});volume.addEventListener('input',()=>{agentAlertPrefs.volume=Math.max(0,Math.min(1,Number(volume.value)||0));volumeOut.value=Math.round(agentAlertPrefs.volume*100)+'%';try{localStorage.setItem('hc_agent_alert_volume_'+String(HCAG.currentUserId||'agent'),String(agentAlertPrefs.volume))}catch(e){}});testSound.addEventListener('click',()=>{unlockAgentAlerts();if(!agentAlertsEnabled){status.textContent='Sound alerts are disabled by the site administrator.';return;}if(agentAlertPrefs.volume<=0){status.textContent='Set the volume above 0 to hear the test sound.';volume.focus();return;}const preview=()=>{playAgentAlert(HCAG.alertSound||'urgent',true);status.textContent=agentAlertMuted?'Previewing the selected ticket sound. Incoming alerts remain muted.':'Playing the selected ticket sound.';};if(agentAlertContext&&agentAlertContext.state==='suspended'){agentAlertContext.resume().then(preview).catch(()=>{status.textContent='The browser did not allow audio playback. Click Test ticket sound again.';});}else preview();});window.addEventListener('hc-web-push-enable-result',e=>{let r=e.detail||{};if(r.status==='blocked'){status.textContent='Notifications are blocked. Click the site icon beside the address bar → Site settings → Notifications → Allow. Return here and click Retry after allowing.';}else if(r.status==='active'){status.textContent='Push notifications are active in this browser.';}else if(r.status==='unsupported'){status.textContent='This browser does not support Web Push notifications.';}else if(r.status==='disabled'){status.textContent='Browser notifications are disabled by the site administrator.';}else if(r.status==='error'){status.textContent='Push setup failed: '+((r.error&&r.error.message)||'Unknown error')+'. Please retry.';}else{status.textContent='Notification permission was not granted. Please try again.';}});window.addEventListener('hc-web-push-state',e=>{let d=e.detail||{};if(d.permission==='denied'){status.textContent='Notifications are blocked. Click the site icon beside the address bar → Site settings → Notifications → Allow. Then click Browser notifications again.';}else if(d.permission==='granted'&&d.subscribed){status.textContent='Push notifications are active in this browser.';}else if(d.permission==='granted'){status.textContent='Permission granted, but push setup is incomplete. Click Browser notifications to finish.';}else if(d.permission==='default'&&status.textContent.indexOf('blocked')!==-1){status.textContent='Permission is available. Click Browser notifications to enable push.';}});wrap.querySelector('#hcAgentCloseAlerts').addEventListener('click',()=>{wrap.hidden=true;toggle.setAttribute('aria-expanded','false');toggle.focus()});update();}catch(error){console.warn('[HelpCenter alerts] Notification settings initialization failed; dashboard controls remain available.',error);}}
 function notifyAgent(title,detail,id,dedupeKey){if(dedupeKey&&!claimCrossTabAlert('notify:'+dedupeKey))return;let alertKind=/assigned|new conversation|new ticket/i.test(String(title))?'new-ticket':'reply';playAgentAlert(HCAG.alertSound||'urgent');let host=ensureToastHost(),node=document.createElement('div');node.className='hc-agent-toast';node.innerHTML='<span class="toast-icon"><i class="fa-solid fa-headset"></i></span><div><strong></strong><small></small></div><button type="button" aria-label="Dismiss notification">×</button>';node.querySelector('strong').textContent=title;node.querySelector('small').textContent=detail;node.querySelector('button').addEventListener('click',()=>node.remove());host.appendChild(node);window.setTimeout(()=>{if(node.isConnected)node.remove();},9000);let hasPush=!!(window.HCWebPush&&typeof window.HCWebPush.isEnabled==='function'&&window.HCWebPush.isEnabled());if(browserAlertsEnabled&&!hasPush&&'Notification'in window&&Notification.permission==='granted'){try{let n=new Notification(title,{body:detail,tag:'hc-agent-'+(id||Date.now()),renotify:false});n.onclick=()=>{window.focus();if(id)openTicket(id,false);n.close();};}catch(e){}}}
 function sendStatusToast(title,detail){let host=ensureToastHost(),node=document.createElement('div');node.className='hc-agent-toast hc-send-status-toast';node.innerHTML='<span class="toast-icon"><i class="fa-solid fa-paper-plane"></i></span><div><strong></strong><small></small></div>';node.querySelector('strong').textContent=title;node.querySelector('small').textContent=detail||'';host.appendChild(node);window.setTimeout(()=>{if(node.isConnected)node.remove();},2600);}
 function relativeAge(value){if(!value)return '—';let d=new Date(String(value).replace(' ','T'));if(Number.isNaN(d.getTime()))return String(value);let sec=Math.max(0,Math.floor((Date.now()-d.getTime())/1000));if(sec<60)return sec+' sec';let min=Math.floor(sec/60);if(min<60)return min+' min';let hr=Math.floor(min/60);if(hr<24)return hr+' hr';let day=Math.floor(hr/24);return day+' d';}
 function updateRelativeTimes(){document.querySelectorAll('[data-relative-time]').forEach(n=>{n.textContent=relativeAge(n.getAttribute('data-relative-time'));});}
 function formatAgentAvailability(seconds){seconds=Math.max(0,Number(seconds)||0);let hours=Math.floor(seconds/3600),minutes=Math.floor((seconds%3600)/60);if(hours>0)return hours+'h '+minutes+'m';return minutes+'m';}
 function syncSelectedTicketCard(ticketId=active){
  const selectedId=Number(ticketId)||0;
  document.querySelectorAll('#tickets .ticket[data-id],#homeTickets .home-ticket-card[data-id]').forEach(card=>{
   const isHome=card.classList.contains('home-ticket-card');
   const selected=selectedId>0&&card.dataset.isHck!=='1'&&Number(card.dataset.id)===selectedId;
   card.classList.toggle('sel',!isHome&&selected);
   card.classList.toggle('is-selected',isHome&&selected);
   if(selected)card.setAttribute('aria-current','true');else card.removeAttribute('aria-current');
  });
 }
 function renderList(rows,counts={}){let previous=new Map(tickets.map(x=>[String(x.id),x]));let wasLoaded=listLoaded;tickets=(rows||[]).map(x=>Object.assign({},x,{is_live:false}));ticketSnapshots=new Map(tickets.map(x=>[String(x.id),{count:Number(x.message_count)||0,last:String(x.last_activity||''),preview:String(x.preview||'')} ]));let assignedCount=document.getElementById('assignedCount'),closedCount=document.getElementById('closedCount'),messageCount=document.getElementById('messageCount'),queueCount=document.getElementById('queueCount');if(queueCount&&counts.queue!==undefined)queueCount.textContent=String(counts.queue);if(assignedCount)assignedCount.textContent=tab==='assigned'?String(counts.assigned??tickets.length):'—';if(closedCount)closedCount.textContent=tab==='closed'?String(counts.closed??tickets.length):'—';if(messageCount)messageCount.textContent=tickets.reduce((n,x)=>n+(Number(x.message_count)||0),0).toLocaleString();
  let hcActive=counts.helpcenter_active==null?NaN:Number(counts.helpcenter_active),hcCapacity=counts.helpcenter_capacity==null?NaN:Number(counts.helpcenter_capacity),hckActive=counts.hck_active==null?NaN:Number(counts.hck_active),hckCapacity=counts.hck_capacity==null?NaN:Number(counts.hck_capacity);
  let hcNode=document.getElementById('hcAgentHelpcenterWorkload'),hckNode=document.getElementById('hcAgentHckWorkload'),hcTotalNode=document.getElementById('hcAgentSharedCount'),hcCapacityNode=document.getElementById('hcAgentSharedCapacity'),availableNode=document.getElementById('hcAgentAvailableToday'),progressNode=document.getElementById('hcAgentSharedProgress'),trackNode=document.getElementById('hcAgentCapacityTrack');
  if(hcTotalNode)hcTotalNode.textContent=Number.isFinite(hcActive)&&hcActive>=0?String(hcActive):'—';
  if(hcCapacityNode)hcCapacityNode.textContent=Number.isFinite(hcCapacity)&&hcCapacity>0?String(hcCapacity):'—';
  if(hcNode)hcNode.textContent=Number.isFinite(hcActive)&&hcActive>=0?hcActive+' / '+(Number.isFinite(hcCapacity)&&hcCapacity>0?hcCapacity:'—'):'—';
  if(hckNode)hckNode.textContent=Number.isFinite(hckActive)&&hckActive>=0?hckActive+' / '+(Number.isFinite(hckCapacity)&&hckCapacity>0?hckCapacity:'—'):'—';
  if(availableNode)availableNode.textContent=formatAgentAvailability(counts.available_seconds_today);
  let capacityPercent=Number.isFinite(hcActive)&&hcActive>=0&&Number.isFinite(hcCapacity)&&hcCapacity>0?Math.min(100,Math.round(hcActive/hcCapacity*100)):0;
  if(progressNode)progressNode.style.width=capacityPercent+'%';
  if(trackNode)trackNode.setAttribute('aria-valuenow',String(capacityPercent));
 let incoming=[];if(tab==='assigned'&&wasLoaded){tickets.forEach(x=>{let prev=previous.get(String(x.id));if(!prev){incoming.push({ticket:x,type:'new'});return;}let changed=(Number(x.message_count)||0)>(Number(prev.message_count)||0)||String(x.last_activity||'')!==String(prev.last_activity||'')||String(x.preview||'')!==String(prev.preview||'');if(changed&&Number(x.id)!==Number(active))incoming.push({ticket:x,type:'reply'});});}if(incoming.length){incoming.forEach(item=>{let x=item.ticket;notifyAgent(item.type==='new'?'New conversation assigned':'New customer reply',(x.title||('#'+x.id))+' · '+(x.visitor_name||'Customer')+' — '+String(x.preview||'Open the conversation to review the latest message.').slice(0,100),Number(x.id),(x.type||'ticket')+':'+Number(x.id)+':'+(x.last_message_id||x.updated_at||''));});}listLoaded=true;let cards=tickets.map(t=>{let sla=t.sla||{},remain=Math.max(0,Number(sla.remaining_seconds)||0),slaClock=String(Math.floor(remain/3600)).padStart(2,'0')+':'+String(Math.floor(remain%3600/60)).padStart(2,'0')+':'+String(remain%60).padStart(2,'0'),slaText=sla.completed?'SLA completed':(sla.due_at?(sla.overdue?'SLA overdue':'SLA due in '+slaClock):'SLA not scheduled');return `<button type="button" class="home-ticket-card" data-id="${t.id}" data-is-hck="${t.is_hck?'1':'0'}" data-open-url="${esc(t.open_url||'')}"><header><span class="hc-ticket-card-heading"><strong title="${esc(t.title||'AI is preparing a conversation title')}">${t.title?esc(t.title):'<span class="hc-title-pending"><i class="fa-solid fa-wand-magic-sparkles"></i> Preparing title…</span>'}</strong><small>#${t.id} · ${esc(t.visitor_name)}</small></span><span class="badge hc-status-badge hc-status-${esc(String(t.status||'').toLowerCase())}"><i class="fa-solid fa-circle"></i> ${esc(t.status)}</span></header><p title="${esc(t.preview||t.issue||'No message preview')}"><i class="fa-regular fa-message hc-card-meta-icon"></i> ${esc(t.preview||t.issue||'No message preview')}</p><footer><span><span class="priority-dot priority-${esc((t.priority||'normal').toLowerCase())}"></span>${esc((t.priority||'normal').toUpperCase())} priority${t.unread? ' · <span class="unread-pill">Unread</span>':''}</span><time data-relative-time="${esc(t.last_activity||t.created_at||'')}" title="${esc(t.last_activity||t.created_at||'')}">${esc(relativeAge(t.last_activity||t.created_at||''))}</time></footer><footer><span><i class="fa-solid fa-user-check hc-card-meta-icon"></i> ${esc(t.assigned_agent_name||HCAG.agentName||'Assigned agent')} · <i class="fa-regular fa-comments hc-card-meta-icon"></i> ${Number(t.message_count)||0}</span><span>${esc(slaText)}</span></footer></button>`}).join('');let empty='<div class="home-empty">No tickets in this queue.</div>';let home=document.getElementById('homeTickets');if(home)home.innerHTML=cards||empty;let title=document.getElementById('homeQueueTitle');if(title)title.textContent=tab==='closed'?'Closed by Me':(tab==='created'?'Created by Me':'Assigned to Me');let count=document.getElementById('homeTicketCount');if(count)count.textContent=tickets.length+' ticket'+(tickets.length===1?'':'s');let hA=document.getElementById('homeAssignedCount'),hC=document.getElementById('homeClosedCount'),hU=document.getElementById('homeUnreadCount'),hS=document.getElementById('homeSlaCount');if(hA)hA.textContent=counts.assigned??(tab==='assigned'?tickets.length:'—');if(hC)hC.textContent=counts.closed??(tab==='closed'?tickets.length:'—');if(hU)hU.textContent=counts.unread??tickets.filter(x=>x.unread).length;let unreadTotal=Number(counts.unread??tickets.filter(x=>x.unread).length)||0;document.title=(unreadTotal?'('+unreadTotal+') ':'')+(document.title.replace(/^\(\d+\)\s*/,''));if(hS)hS.textContent=counts.sla_risk??tickets.filter(x=>x.sla&&x.sla.due_at&&(x.sla.overdue||x.sla.due_soon)).length;let left=document.getElementById('tickets');if(left)left.innerHTML=tickets.map(t=>`<div class="ticket ${active==t.id?'sel':''}" data-id="${t.id}" data-is-hck="${t.is_hck?'1':'0'}" data-open-url="${esc(t.open_url||'')}"><div class="hc-ticket-list-heading"><strong title="${esc(t.title||'AI is preparing a conversation title')}">${t.title?esc(t.title):'<span class="hc-title-pending"><i class="fa-solid fa-wand-magic-sparkles"></i> Preparing title…</span>'}</strong><span class="badge hc-status-badge hc-status-${esc(String(t.status||'').toLowerCase())}"><i class="fa-solid fa-circle"></i> ${esc(t.status)}</span></div><small class="hc-ticket-list-customer"><i class="fa-solid fa-hashtag"></i> ${t.id} · <i class="fa-regular fa-user"></i> ${esc(t.visitor_name)} · <i class="fa-solid fa-user-check"></i> ${esc(t.assigned_agent_name||HCAG.agentName||'Assigned agent')}</small><small class="hc-ticket-preview" title="${esc(t.preview||t.issue||'No message preview')}"><i class="fa-regular fa-message"></i> ${esc(t.preview||t.issue||'No message preview')}</small><small class="inbox-card-meta"><span class="priority-dot priority-${esc((t.priority||'normal').toLowerCase())}"></span>${esc((t.priority||'normal').toUpperCase())} priority${t.unread?' · <span class="unread-pill">Unread</span>':''}</small><small><i class="fa-regular fa-clock"></i> <time data-relative-time="${esc(t.last_activity||t.created_at||'')}">${esc(relativeAge(t.last_activity||t.created_at||''))}</time></small></div>`).join('')||'<div class="empty" style="padding:25px">No conversations in this queue.</div>';updateRelativeTimes();syncSelectedTicketCard(active);}
 async function loadList(q,options={}){
  const silent=!!options.silent;if(silent&&listInteractiveBusy)return tickets;const seq=++listRequestSeq,requestTab=tab;if(!silent)listInteractiveBusy=true;
  let term=q===undefined?'':String(q||'').trim();
  let listNode=$('#tickets'),homeNode=$('#homeTickets');
  if(!silent){
   if(listNode){listNode.setAttribute('aria-busy','true');if(!tickets.length)listNode.innerHTML='<div class="hc-modern-loader" role="status"><span class="hc-loader-orb"><i></i><i></i><i></i></span><strong>Loading your queue</strong><small>Syncing conversations and assignments</small><span class="hc-loader-track"><i></i></span></div>';}
   if(homeNode){homeNode.setAttribute('aria-busy','true');if(!tickets.length)homeNode.innerHTML='<div class="hc-modern-loader" role="status"><span class="hc-loader-orb"><i></i><i></i><i></i></span><strong>Loading your queue</strong><small>Syncing conversations and assignments</small><span class="hc-loader-track"><i></i></span></div>';}
   document.querySelectorAll('.tab').forEach(b=>b.setAttribute('aria-busy','true'));
  }
  try{
   if(requestTab==='assigned'){
    let pair=await Promise.all([post('hc_agent_list',{tab:'assigned',q:term}),post('hc_agent_live_list',{q:term})]);
    if(seq!==listRequestSeq||requestTab!==tab)return tickets;
    if(pair[0].success&&pair[1].success){
     let normal=(pair[0].data.tickets||[]).map(x=>Object.assign({},x,{is_live:false,has_live:false}));
     let live=(pair[1].data.tickets||[]).map(x=>Object.assign({},x,{is_live:false,has_live:true}));
     let merged=new Map();normal.forEach(x=>merged.set(String(x.id),x));
     live.forEach(x=>{let key=String(x.id),base=merged.get(key);if(base){base.has_live=true;base.agent_connected=!!x.agent_connected;base.live_message_count=Number(x.message_count)||0;}else{merged.set(key,Object.assign({},x,{is_live:false,has_live:true}));}});
     let rows=Array.from(merged.values()).sort((a,b)=>String(b.last_activity||b.created_at||'').localeCompare(String(a.last_activity||a.created_at||'')));
     renderList(rows,pair[0].data.counts||{});
    }else throw new Error(pair[0].data?.message||pair[1].data?.message||'Could not load assigned work');
   }else{
    let r=await post('hc_agent_list',{tab:requestTab,q:term});
    if(seq!==listRequestSeq||requestTab!==tab)return tickets;
    if(r.success)renderList((r.data.tickets||[]).map(x=>Object.assign({},x,{is_live:false})),r.data.counts||{});
    else throw new Error(r.data?.message||'Could not load tickets');
   }
   return tickets;
  }catch(e){
   if(!silent&&seq===listRequestSeq&&requestTab===tab&&!tickets.length){
    if($('#tickets'))$('#tickets').innerHTML='<div class="empty" style="padding:25px">'+esc(e.message||'Connection problem. Refresh to retry.')+'</div>';
    if($('#homeTickets'))$('#homeTickets').innerHTML='<div class="home-empty">'+esc(e.message||'Could not load this queue. Please retry.')+'</div>';
   }
   return tickets;
  }finally{
   if(!silent&&seq===listRequestSeq){listInteractiveBusy=false;if(listNode)listNode.removeAttribute('aria-busy');if(homeNode)homeNode.removeAttribute('aria-busy');document.querySelectorAll('.tab').forEach(b=>b.removeAttribute('aria-busy'));}
  }
 }

 let ticketRealtimeConnection=null,ticketRealtimeConnectPromise=null,ticketRealtimeId=0,ticketRealtimePending=0,ticketRealtimeGeneration=0,ticketRealtimeConnected=false,ticketRealtimeRetryTimer=null,ticketRealtimeRetryAttempt=0,ticketRefreshQueued=false,ticketRefreshForceFull=false,ticketServerReadyId=0,ticketReadyPublishedId=0,liveAfter=0,liveAiAfter=0;
 function configureTicketFallback(){
  if(ticketTimer)clearInterval(ticketTimer);ticketTimer=null;
  if(!active||activeHck)return;
  ticketTimer=setInterval(()=>{if(active&&!activeHck&&!document.hidden&&$('#workspace')&&!$('#workspace').classList.contains('hidden')){if(pollBusy)ticketRefreshQueued=true;else openTicket(active,true)}},ticketRealtimeConnected?5000:1500);
 }
 function configureLiveConversationFallback(){
  if(liveConversationTimer)clearInterval(liveConversationTimer);liveConversationTimer=null;
  // Standalone live conversations have activeLive set and active (ticket ID)
  // equal to zero. Poll the live-conversation endpoint, not openTicket(0).
  // The old fallback silently did nothing whenever Ably missed an event.
  if(activeLive&&!active&&!activeHck&&!activeHckOriginConverted&&!document.hidden){
   liveConversationTimer=setInterval(()=>{
    const conversationId=Number(activeLive)||0;
    if(conversationId&&!document.hidden)refreshLiveConversation(conversationId);
   },ticketRealtimeConnected?1500:1200);
  }
 }
 async function refreshLiveConversation(id,forceFull=false){
  id=Number(id)||0;if(!id||id!==activeLive||activeHck||activeHckOriginConverted)return;
  if(document.hidden){if(forceFull||liveConversationForceFullQueued){liveConversationRefreshQueued=true;liveConversationForceFullQueued=true;}return;}
  if(liveConversationBusy){liveConversationRefreshQueued=true;liveConversationForceFullQueued=liveConversationForceFullQueued||!!forceFull;return;}
  forceFull=!!(forceFull||liveConversationForceFullQueued);
  liveConversationForceFullQueued=false;
  liveConversationBusy=true;
  const messagesNode=$('#messages');
  const wasNearBottom=messagesNode?messagesNode.scrollHeight-messagesNode.scrollTop-messagesNode.clientHeight<100:true;
  const previousScrollTop=messagesNode?messagesNode.scrollTop:0;
  if(forceFull){liveAfter=0;liveAiAfter=0;}
  try{
   const r=await post('hc_agent_live_ticket',{conversation_id:id,after_sequence:liveAfter,ai_after_sequence:liveAiAfter,after_id:0,ai_after_id:0});
   if(!r.success)throw new Error(r.data?.message||'Live conversation refresh failed.');
   const d=r.data||{},t=d.ticket||{},issue=String(t.issue||'').trim();
   liveAfter=Math.max(liveAfter,Number(d.last_sequence)||0);liveAiAfter=Math.max(liveAiAfter,Number(d.last_ai_sequence)||0);
   const norm=v=>String(v||'').replace(/<[^>]*>/g,' ').replace(/\s+/g,' ').trim().toLocaleLowerCase();
   let incoming=Array.isArray(d.messages)?d.messages.slice():[];
   if(issue&&!incoming.some(m=>m.sender_type==='visitor'&&norm(m.content)===norm(issue)))incoming.push({id:-Math.abs(id),message_key:'initial-concern:'+id,sender_type:'visitor',sender_name:t.visitor_name||'Customer',content:issue,created_at:t.created_at||'',is_initial_concern:true});
   incoming.sort(compareAgentMessages);
   // Preserve both durable ordering cursors and the message's source identity.
   // The previous mapper discarded these fields, forcing the DOM sorter to
   // fall back to client-visible timestamps and AUTO_INCREMENT IDs.
   const rows=incoming.map(m=>({id:m.id,message_key:m.message_key||((m.source_type==='ai'?'ai:':'ticket:')+(m.source_id||m.id||0)),source_type:m.source_type||(m.is_initial_concern?'initial_concern':'ticket'),source_id:Number(m.source_id)||0,ticket_sequence:Number(m.ticket_sequence)||0,conversation_sequence:Number(m.conversation_sequence)||0,client_message_id:m.client_message_id||'',is_initial_concern:!!m.is_initial_concern,sender_type:m.sender_type,sender_name:m.sender_name,content:m.content,created_at:m.created_at,attachment_url:m.attachment_url,attachment_name:m.attachment_name,attachment_mime:m.attachment_mime,attachment_kind:m.attachment_kind}));
   if(forceFull){
    known.clear();
    activityTimelineRows=rows.slice();
    renderTicketActivity(activityTimelineRows);
    if(messagesNode)messagesNode.innerHTML='';
    rows.forEach(m=>{if(m.attachment_name)m.content=(m.content?m.content+'\n':'')+'Attachment: '+m.attachment_name;});
    appendUnique(rows,true);
    refreshAgentTranscriptGrouping();
    if(messagesNode){messagesNode.scrollTop=wasNearBottom?messagesNode.scrollHeight:previousScrollTop;}
    await loadWorkspaceExtras(id,rows,t);
   }else{
    const fresh=rows.filter(m=>!known.has(msgKey(m)));
    if(fresh.length){activityTimelineRows=activityTimelineRows.concat(fresh);let activitySeen=new Set();activityTimelineRows=activityTimelineRows.filter(m=>{let k=msgKey(m);if(activitySeen.has(k))return false;activitySeen.add(k);return true;});renderTicketActivity(activityTimelineRows);fresh.forEach(m=>{if(m.attachment_name)m.content=(m.content?m.content+'\n':'')+'Attachment: '+m.attachment_name;});const added=appendUnique(fresh,false);let customerRows=fresh.filter(m=>m.sender_type==='visitor');if(added&&customerRows.length){let last=customerRows[customerRows.length-1];notifyAgent('New customer message','#'+id+' · '+String(last.content||'New message received').replace(/\s+/g,' ').slice(0,115),id,'message:'+id+':'+msgKey(last));}}
   }
   if(t.issue&&$('#detailIssue'))$('#detailIssue').textContent=t.issue;
   if(d.customer_history)renderCustomerHistory(d.customer_history);
  }catch(e){if(forceFull){liveConversationForceFullQueued=true;liveConversationRefreshQueued=true;}console.warn('Live conversation background refresh failed:',e.message||e);}
  finally{
   liveConversationBusy=false;
   // If another realtime/poll tick occurred during an in-flight request, run
   // one catch-up immediately. Coalesce bursts instead of dropping them.
   if(liveConversationRefreshQueued){
    const forceFullQueued=liveConversationForceFullQueued;
    liveConversationRefreshQueued=false;
    liveConversationForceFullQueued=false;
    const currentId=Number(activeLive)||0;
    if(currentId&&!active&&!activeHck&&!activeHckOriginConverted&&!document.hidden){
     window.setTimeout(()=>refreshLiveConversation(currentId,forceFullQueued),0);
    }
   }
  }
 }
 function agentTypingBubble(box,className,label){
  if(!box)return null;
  let node=box.querySelector('.'+className);
  if(!node){
   node=document.createElement('div');node.className=className;node.setAttribute('role','status');node.setAttribute('aria-live','polite');
   let text=document.createElement('span');text.className='hc-agent-typing-label';text.textContent=label;node.appendChild(text);
   let dots=document.createElement('span');dots.className='hc-agent-typing-dots';dots.setAttribute('aria-hidden','true');
   for(let i=0;i<3;i++){let dot=document.createElement('i');dots.appendChild(dot);}
   node.appendChild(dots);
  }
  box.appendChild(node);
  return node;
 }
 function setHelpCenterCustomerTypingIndicator(typing,ticketId){
  if(Number(active)!==Number(ticketId))return;
  const box=$('#messages');
  if(hcCustomerTypingExpiry){clearTimeout(hcCustomerTypingExpiry);hcCustomerTypingExpiry=null;}
  if(!typing){if(hcCustomerTypingNode){hcCustomerTypingNode.remove();hcCustomerTypingNode=null;}return;}
  hcCustomerTypingNode=agentTypingBubble(box,'hc-agent-typing-indicator','Customer is typing');
  hcCustomerTypingExpiry=setTimeout(()=>setHelpCenterCustomerTypingIndicator(false,ticketId),4800);
 }
 function sendHelpCenterAgentTyping(typing,ticketId){
  ticketId=Number(ticketId)||0;if(!ticketId)return Promise.resolve(false);
  return post('hc_ai_escalation_admin_typing',{ticket_id:ticketId,typing:typing?1:0}).then(r=>!!(r&&r.success)).catch(()=>false);
 }
 function stopHelpCenterAgentTyping(){
  if(hcAgentTypingTimer){clearTimeout(hcAgentTypingTimer);hcAgentTypingTimer=null;}
  const ticketId=hcAgentTypingActiveTicket||Number(active||activeLive||0);
  if(hcAgentTypingActiveTicket)sendHelpCenterAgentTyping(false,ticketId);
  hcAgentTypingActiveTicket=0;
 }
 function pingHelpCenterAgentTyping(hasText){
  const ticketId=Number(active||activeLive||0);if(!ticketId||activeHck||crmComposerMode==='note')return;
  if(!hasText){stopHelpCenterAgentTyping();return;}
  const now=Date.now();
  if(hcAgentTypingActiveTicket!==ticketId||now-hcAgentTypingLastSentAt>1700){
   hcAgentTypingLastSentAt=now;hcAgentTypingActiveTicket=ticketId;sendHelpCenterAgentTyping(true,ticketId);
  }
  if(hcAgentTypingTimer)clearTimeout(hcAgentTypingTimer);
  hcAgentTypingTimer=setTimeout(()=>stopHelpCenterAgentTyping(),2700);
 }
 function setHckCustomerTypingIndicator(typing,ticketId){
  if(Number(activeHck)!==Number(ticketId))return;
  const box=$('#messages');
  if(hckCustomerTypingExpiry){clearTimeout(hckCustomerTypingExpiry);hckCustomerTypingExpiry=null;}
  if(!typing){if(hckCustomerTypingNode){hckCustomerTypingNode.remove();hckCustomerTypingNode=null;}return;}
  hckCustomerTypingNode=agentTypingBubble(box,'hc-hck-typing-indicator','Customer is typing');
  hckCustomerTypingExpiry=setTimeout(()=>setHckCustomerTypingIndicator(false,ticketId),4800);
 }
 function publishHckAgentTyping(ticketId,typing){
  ticketId=Number(ticketId)||0;if(!ticketId)return Promise.resolve(false);
  const ready=hckRealtimeConnectPromise||Promise.resolve(hckRealtimeConnection);
  return Promise.resolve(ready).then(connection=>{
   if(!connection||Number(activeHck)!==ticketId)return false;
   return connection.publishTo('hck-agent-'+ticketId,'hck.typing',{ticket_id:ticketId,typing:!!typing,sender_type:'agent'}).then(()=>true).catch(error=>{console.debug('[HCK] Agent typing signal could not be sent.',error);return false;});
  }).catch(()=>false);
 }
 function stopHckAgentTyping(){
  if(hckAgentTypingTimer){clearTimeout(hckAgentTypingTimer);hckAgentTypingTimer=null;}
  const ticketId=hckAgentTypingActiveTicket||Number(activeHck)||0;
  if(hckAgentTypingActiveTicket)publishHckAgentTyping(ticketId,false);
  hckAgentTypingActiveTicket=0;
 }
 function pingHckAgentTyping(hasText){
  const ticketId=Number(activeHck)||0;if(!ticketId||crmComposerMode==='note')return;
  if(!hasText){stopHckAgentTyping();return;}
  const now=Date.now();
  if(hckAgentTypingActiveTicket!==ticketId||now-hckAgentTypingLastSentAt>1500){
   hckAgentTypingLastSentAt=now;hckAgentTypingActiveTicket=ticketId;publishHckAgentTyping(ticketId,true);
  }
  if(hckAgentTypingTimer)clearTimeout(hckAgentTypingTimer);
  hckAgentTypingTimer=setTimeout(()=>stopHckAgentTyping(),2700);
 }
 function messageSenderIsVisitor(message){return !!message&&['visitor','customer'].includes(String(message.sender_type||''));}
 function publishAgentReady(id){
  id=Number(id)||0;
  if(!id||Number(active)!==id||ticketServerReadyId!==id||!ticketRealtimeConnected||!ticketRealtimeConnection||ticketReadyPublishedId===id)return;
  ticketReadyPublishedId=id;
  ticketRealtimeConnection.publishTo('hc-agent-reply-'+id,'agent.ready',{ticket_id:id,occurred_at:Date.now()}).catch(error=>{console.warn('[HelpCenter Ably] Agent-ready signal failed.',{ticket_id:id,error:error});if(ticketReadyPublishedId===id)ticketReadyPublishedId=0;});
 }
 function connectTicketRealtime(id){
  id=Number(id)||0;
  if(!id)return Promise.reject(new Error('A valid HelpCenter ticket ID is required for realtime.'));
  if(!window.HCRealtimeClient||!window.Ably){
   ticketRealtimeConnected=false;configureTicketFallback();
   if(ticketRealtimeRetryTimer)clearTimeout(ticketRealtimeRetryTimer);
   const missingDelay=Math.min(30000,1000*Math.pow(2,Math.min(ticketRealtimeRetryAttempt++,5)));
   ticketRealtimeRetryTimer=window.setTimeout(()=>{ticketRealtimeRetryTimer=null;if(Number(active)===id&&!ticketRealtimeConnection&&!ticketRealtimePending)connectTicketRealtime(id).catch(()=>{});},missingDelay);
   return Promise.reject(new Error('The Ably SDK or HelpCenter realtime client is unavailable. Check that both scripts loaded successfully.'));
  }

  if(ticketRealtimeId===id){
   // All callers for the same ticket must share the exact in-flight promise.
   if(ticketRealtimeConnectPromise)return ticketRealtimeConnectPromise;
   if(ticketRealtimeConnection){
    const state=ticketRealtimeConnection.client&&ticketRealtimeConnection.client.connection?ticketRealtimeConnection.client.connection.state:'';
    const failedChannel=Array.isArray(ticketRealtimeConnection.channels)&&ticketRealtimeConnection.channels.some(channel=>channel&&channel.state==='failed');
    if(state!=='failed'&&state!=='closed'&&!failedChannel)return Promise.resolve(ticketRealtimeConnection);
    try{ticketRealtimeConnection.close();}catch(e){}
    ticketRealtimeConnection=null;
   }
   // A pending marker without its promise is an orphaned state, not a reason
   // to return null. Reset it and start a real connection attempt below.
   if(ticketRealtimePending===id){ticketRealtimePending=0;ticketRealtimeId=0;}
  }

  if(ticketRealtimeRetryTimer){clearTimeout(ticketRealtimeRetryTimer);ticketRealtimeRetryTimer=null;}
  const generation=++ticketRealtimeGeneration;
  if(ticketRealtimeConnection){try{ticketRealtimeConnection.close();}catch(e){}ticketRealtimeConnection=null;}
  ticketRealtimeConnectPromise=null;
  ticketRealtimeId=id;
  ticketRealtimePending=id;
  ticketRealtimeConnected=false;
  configureTicketFallback();

  const rawConnectionPromise=window.HCRealtimeClient.connect({
   ajaxUrl:HCAG.ajax,
   nonce:HCAG.nonce,
   channelType:'agent_ticket',
   ticketId:id,
   recoveryScope:'helpcenter-agent-ticket:'+id
  },function(ev,eventName,channelName){
   if(generation!==ticketRealtimeGeneration||Number(active)!==id||Number(ev.ticket_id)!==id)return;
   if(eventName==='typing.visitor'){setHelpCenterCustomerTypingIndicator(!!ev.typing,id);return;}
   if(channelName==='hc-customer-msg-'+id){
    if(!['customer.message','message.created'].includes(eventName)||!ev.message){requestTicketRefresh();return;}
    console.info('[HC Support Realtime] Agent browser received customer message from Ably.',{ticket_id:id,client_message_id:ev.message.client_message_id||''});
    setHelpCenterCustomerTypingIndicator(false,id);
    let direct=Object.assign({},ev.message,{sender_type:'visitor',sender_name:ev.message.sender_name||'Customer'});
    // The customer's fast-path event is deliberately sent before the database
    // POST finishes and therefore normally has id=0. Render it as a provisional
    // bottom-pinned bubble instead of dropping it and waiting for HTTP polling.
    // The committed ticket row replaces this bubble by client_message_id.
    if(!(Number(direct.id)>0)&&!direct.client_message_id){requestTicketRefresh();return;}
    if(!(Number(direct.id)>0))direct._hc_pending=true;
    let directAdded=appendUnique([direct],false);
    if(directAdded)notifyAgent('New customer message','#'+id+' · '+String(direct.content||'New message received').replace(/\s+/g,' ').slice(0,115),id,'direct:'+id+':'+String(direct.client_message_id||direct.created_at||Date.now()));
    // Reconcile from the last committed server cursor. A realtime event is a
    // delivery hint, never a safe cursor: a lower sequence may still be in flight.
    requestTicketRefresh();
    return;
   }
   if(eventName==='ticket.updated'||eventName==='message.updated'||eventName==='message.deleted'){requestTicketRefresh(true);return;}
   if(ev.message){
    if(messageSenderIsVisitor(ev.message))setHelpCenterCustomerTypingIndicator(false,id);
    let message=ev.message,added=appendUnique([message],false);
    if(added&&message.sender_type==='visitor')notifyAgent('New customer message','#'+id+' · '+String(message.content||'New message received').replace(/\s+/g,' ').slice(0,115),id,'ticket:'+id+':'+msgKey(message));
    // Do not advance after/afterSequence from an individual event.
    // The ordered HTTP response is the only authoritative cursor.
    requestTicketRefresh();
    return;
   }
   requestTicketRefresh();
  },function(state,reason){
   if(generation!==ticketRealtimeGeneration)return;
   ticketRealtimeConnected=state==='connected';
   configureTicketFallback();
   if(ticketRealtimeConnected){
    ticketRealtimeRetryAttempt=0;
    if(ticketRealtimeRetryTimer){clearTimeout(ticketRealtimeRetryTimer);ticketRealtimeRetryTimer=null;}
    publishAgentReady(id);
    requestTicketRefresh(true);
    return;
   }
   if(state==='failed'||state==='closed'){
    const staleConnection=ticketRealtimeConnection;
    ticketRealtimeConnection=null;
    ticketRealtimeConnectPromise=null;
    ticketRealtimePending=0;
    ticketRealtimeId=0;
    const retryGeneration=++ticketRealtimeGeneration;
    if(staleConnection){try{staleConnection.close();}catch(e){}}
    if(ticketRealtimeRetryTimer)clearTimeout(ticketRealtimeRetryTimer);
    const retryDelay=Math.min(30000,1000*Math.pow(2,Math.min(ticketRealtimeRetryAttempt++,5)));
    ticketRealtimeRetryTimer=window.setTimeout(()=>{
     ticketRealtimeRetryTimer=null;
     if(retryGeneration===ticketRealtimeGeneration&&Number(active)===id&&!ticketRealtimeConnection&&!ticketRealtimePending){connectTicketRealtime(id).catch(error=>console.warn('[HelpCenter Ably] Scheduled ticket reconnect failed.',error));}
    },retryDelay);
   }
  });

  let pending;
  pending=Promise.resolve(rawConnectionPromise).then(connection=>{
   // A connection attempt belongs to the generation that created it. Never
   // let an old ticket attempt recursively start a new connection: doing so
   // can replace the connection for the ticket the agent has since opened.
   if(generation!==ticketRealtimeGeneration||ticketRealtimePending!==id||ticketRealtimeId!==id){
    if(connection&&typeof connection.close==='function')connection.close();
    const replacement=(ticketRealtimeId===id&&ticketRealtimeConnectPromise&&ticketRealtimeConnectPromise!==pending)
     ?ticketRealtimeConnectPromise:null;
    if(replacement)return replacement;
    const superseded=new Error('This ticket realtime connection attempt was superseded by a newer ticket selection.');
    superseded.code='HC_REALTIME_ATTEMPT_SUPERSEDED';
    throw superseded;
   }
   // If the agent switched away while this connection was attaching, close
   // this attempt and report a context change. Returning null here used to
   // hide the cause and made the send loop retry a connection that no longer
   // belonged to the active workspace.
   if(Number(active)!==id){
    if(connection&&typeof connection.close==='function')connection.close();
    if(ticketRealtimeConnectPromise===pending)ticketRealtimeConnectPromise=null;
    if(ticketRealtimePending===id)ticketRealtimePending=0;
    if(ticketRealtimeId===id)ticketRealtimeId=0;
    ticketRealtimeConnected=false;
    const changed=new Error('The active ticket changed before its realtime connection finished attaching.');
    changed.code='HC_REALTIME_TICKET_CONTEXT_CHANGED';
    throw changed;
   }
   ticketRealtimeConnection=connection;
   ticketRealtimePending=0;
   ticketRealtimeRetryAttempt=0;
   if(ticketRealtimeRetryTimer){clearTimeout(ticketRealtimeRetryTimer);ticketRealtimeRetryTimer=null;}
   publishAgentReady(id);
   return connection;
  }).catch(error=>{
   if(generation===ticketRealtimeGeneration){
    if(ticketRealtimePending===id)ticketRealtimePending=0;
    ticketRealtimeId=0;
    ticketRealtimeConnected=false;
    ticketRealtimeConnection=null;
    if(ticketRealtimeConnectPromise===pending)ticketRealtimeConnectPromise=null;
    configureTicketFallback();
    if(ticketRealtimeRetryTimer)clearTimeout(ticketRealtimeRetryTimer);
    const retryDelay=Math.min(30000,1000*Math.pow(2,Math.min(ticketRealtimeRetryAttempt++,5)));
    ticketRealtimeRetryTimer=window.setTimeout(()=>{
     ticketRealtimeRetryTimer=null;
     if(generation===ticketRealtimeGeneration&&Number(active)===id&&!ticketRealtimeConnection&&!ticketRealtimePending){connectTicketRealtime(id).catch(retryError=>console.warn('[HelpCenter Ably] Scheduled ticket reconnect failed.',retryError));}
    },retryDelay);
   }
   // Preserve the real auth/channel/Ably error for the waiting send operation.
   if(error&&error.code==='HC_REALTIME_ATTEMPT_SUPERSEDED'){
    console.debug('[HelpCenter Ably] Ignored a stale ticket connection attempt.',{ticket_id:id,generation:generation,current_generation:ticketRealtimeGeneration,current_ticket:ticketRealtimeId,active_ticket:Number(active)||0});
   }
   throw error;
  });
  ticketRealtimeConnectPromise=pending;
  return pending;
 }

 function requestTicketRefresh(forceFull=false){if(activeHck)return;const ticketId=activeSupportTicketId();if(!ticketId)return;if(activeLive&&!active){refreshLiveConversation(ticketId,forceFull);return;}if(pollBusy){ticketRefreshQueued=true;ticketRefreshForceFull=ticketRefreshForceFull||!!forceFull;return;}ticketRefreshForceFull=false;openTicket(ticketId,!forceFull);}
 function goHome(){stopHelpCenterAgentTyping();stopHckAgentTyping();setHelpCenterCustomerTypingIndicator(false,active);setHckCustomerTypingIndicator(false,activeHck);closeHckAgentRealtime();$('#hcLiveSupportInfoCard').hidden=true;if(liveConversationTimer)clearInterval(liveConversationTimer);liveConversationTimer=null;$('#hckHandoffBrief').hidden=true;$('#hckHandoffBriefBody').textContent='';if(hckPreviousTimer)clearInterval(hckPreviousTimer);hckPreviousTimer=null;activeHckOriginConverted=false;$('#handoffBanner').hidden=true;if(ticketTimer)clearInterval(ticketTimer);ticketTimer=null;if(hckPreviousTimer)clearInterval(hckPreviousTimer);hckPreviousTimer=null;layout.classList.remove('details-open','inbox-open','ticket-mode','open');layout.classList.add('home-mode');active=0;syncSelectedTicketCard(0);activeLive=0;liveConversationRefreshQueued=false;liveConversationForceFullQueued=false;liveConversationBusy=false;ticketRefreshQueued=false;ticketRefreshForceFull=false;activeHck=0;tickets=[];ticketSnapshots.clear();listLoaded=false;crmPrivateNotes=[];crmSideRows=[];renderPrivateNotes();renderSideRows();ticketRealtimeGeneration++;if(ticketRealtimeRetryTimer){clearTimeout(ticketRealtimeRetryTimer);ticketRealtimeRetryTimer=null;}ticketRealtimeId=0;ticketRealtimePending=0;ticketRealtimeConnected=false;ticketRealtimeConnectPromise=null;ticketRealtimeRetryAttempt=0;ticketServerReadyId=0;ticketReadyPublishedId=0;if(ticketRealtimeConnection){ticketRealtimeConnection.close();ticketRealtimeConnection=null;}configureTicketFallback();known.clear();$('#workspace').classList.add('hidden');$('#blank').classList.add('hidden');$('#homeOverview').style.display='block';$('#sideTitle').textContent='Workspace';$('#sideSubtitle').textContent='Choose a ticket queue';$('#messages').innerHTML='';$('#detailName').textContent='—';$('#detailEmail').textContent='—';$('#detailId').textContent='—';$('#detailPriority').textContent='—';$('#detailStatus').textContent='—';$('#detailAssignedTo').textContent='—';$('#detailIssue').textContent='Select a conversation to view its details.';$('#customerHistory').innerHTML='<span class="muted">Customer history will appear when you open a conversation.</span>';$('#detailAttachments').innerHTML='<span class="muted">No conversation selected</span>';$('#summarySide').textContent='Open a conversation to view or generate its summary.';$('#convertLiveToHck').hidden=true;$('#convertLiveStatus').innerHTML='';$('#convertLiveStatus').hidden=true;$('#convertLiveStatus').classList.remove('is-visible');let homeRouteTab=homeTab||tab;let u=agentRouteUrl({tab:homeRouteTab});history.replaceState({tab:homeRouteTab},'',u);tab=homeRouteTab;loadList();}
 let hcRealtimeConnection=null,hcRealtimeConnectPromise=null,hcRealtimeConnected=false,listTimer=null,ticketTimer=null,hcInboxRetryTimer=null,hcInboxRetryAttempt=0,hcInboxGeneration=0;
 function configureRealtimeFallback(connected){
  hcRealtimeConnected=!!connected;
  if(listTimer)clearInterval(listTimer);listTimer=null;
  // Staff inbox events are the fast lane. A short HTTP reconciliation remains
  // available while the browser reconnects or Cloudflare blocks the SDK.
  {let delay=hcRealtimeConnected?5000:2500;listTimer=setInterval(()=>{if(!document.hidden&&!active&&!activeLive&&!activeHck)loadList(undefined,{silent:true});},delay);}
  configureTicketFallback();configureHckPreviousFallback();configureLiveConversationFallback();
 }
 function scheduleAgentInboxReconnect(){
  if(hcInboxRetryTimer)clearTimeout(hcInboxRetryTimer);
  const delay=Math.min(30000,1000*Math.pow(2,Math.min(hcInboxRetryAttempt++,5)));
  hcInboxRetryTimer=setTimeout(()=>{hcInboxRetryTimer=null;connectAgentInboxRealtime();},delay);
 }
 function connectAgentInboxRealtime(){
  if(hcRealtimeConnectPromise||!window.HCRealtimeClient||!window.Ably){
   if(!window.HCRealtimeClient||!window.Ably){console.error('[HC Support Realtime] Ably SDK or HelpCenter realtime module is missing. Check script requests and Cloudflare Rocket Loader.');configureRealtimeFallback(false);scheduleAgentInboxReconnect();}
   return;
  }
  const generation=++hcInboxGeneration;
  hcRealtimeConnected=false;configureRealtimeFallback(false);
  const pending=window.HCRealtimeClient.connect({ajaxUrl:HCAG.ajax,nonce:HCAG.nonce,channelType:'support',recoveryScope:'helpcenter-agent-inbox'},function(ev,eventName){
   if(eventName==='agent.announcement'){window.dispatchEvent(new CustomEvent('hc-agent-announcement-event',{detail:ev||{}}));return;}
   if(eventName==='agent.queue'){applyAgentQueueReadOnlyEvent(ev||{});return;}
   let typingEvent=String(eventName||'').indexOf('typing.')===0;if(typingEvent)return;
   let eventTicket=Number(ev.ticket_id)||0;
   if(active&&eventTicket===Number(active)){requestTicketRefresh();return;}
   if(activeLive&&eventTicket===Number(activeLive)){refreshLiveConversation(activeLive);return;}
   loadList(undefined,{silent:true});
  },function(state,reason){
   if(generation!==hcInboxGeneration)return;
   configureRealtimeFallback(state==='connected');
   if(state==='connected'){
    hcInboxRetryAttempt=0;if(hcInboxRetryTimer){clearTimeout(hcInboxRetryTimer);hcInboxRetryTimer=null;}
    loadList(undefined,{silent:true});if(active)requestTicketRefresh();if(activeLive)refreshLiveConversation(activeLive);
   }else if(state==='failed'||state==='closed'){
    console.error('[HC Support Realtime] Agent inbox connection is terminal; obtaining a fresh token.',reason||'');
    const staleInbox=hcRealtimeConnection;hcRealtimeConnection=null;hcRealtimeConnectPromise=null;hcInboxGeneration++;
    if(staleInbox){try{staleInbox.close();}catch(closeError){}}
    scheduleAgentInboxReconnect();
   }
  }).then(connection=>{
   if(generation!==hcInboxGeneration){connection.close();return null;}
   hcRealtimeConnection=connection;hcInboxRetryAttempt=0;return connection;
  }).catch(error=>{
   if(generation!==hcInboxGeneration)return null;
   console.error('[HC Support Realtime] Agent inbox failed to attach.',error);
   hcRealtimeConnection=null;scheduleAgentInboxReconnect();return null;
  }).finally(()=>{if(generation===hcInboxGeneration)hcRealtimeConnectPromise=null;});
  hcRealtimeConnectPromise=pending;
 }
 connectAgentInboxRealtime();

 function attachmentItemHTML(attachment){
   let a=attachment||{},rawUrl=String(a.url||''),rawName=String(a.name||a.filename||'Attachment'),mime=String(a.mime||a.mime_type||''),kind=String(a.kind||'');
   if(!rawUrl||!(rawUrl.indexOf('https://')===0||rawUrl.indexOf('http://')===0||rawUrl.charAt(0)==='/'))return '';
   if(!kind){kind=mime.indexOf('image/')===0?'image':(mime.indexOf('video/')===0?'video':'file');}
   let url=esc(rawUrl),name=esc(rawName),safeMime=esc(mime);
   let download='<a class="hc-attachment-download" href="'+url+'" download="'+name+'" aria-label="Download '+name+'"><i class="fa-solid fa-download" aria-hidden="true"></i><span>Download</span></a>';
   if(kind==='image'||mime.indexOf('image/')===0){
    return '<div class="msg-attachment inline-media hc-image-only hc-multi-attachment"><button type="button" class="hc-image-preview-trigger" data-preview-url="'+url+'" data-preview-name="'+name+'" data-preview-kind="image" data-preview-mime="'+safeMime+'" aria-label="View '+name+'"><img src="'+url+'" alt="'+name+'" loading="lazy" decoding="async" referrerpolicy="same-origin"></button><small>'+name+'</small>'+download+'</div>';
   }
   if(kind==='video'||mime.indexOf('video/')===0){
    return '<div class="msg-attachment inline-media hc-multi-attachment"><small>Video · '+name+'</small><video src="'+url+'" controls preload="metadata" playsinline></video>'+download+'</div>';
   }
   if(mime==='application/pdf'){
    return '<div class="msg-attachment inline-media hc-multi-attachment"><small>Document · '+name+'</small><iframe src="'+url+'" title="'+name+'" loading="lazy" sandbox style="width:min(100%,520px);height:300px;border:1px solid #e1e5ef;border-radius:9px;background:#fff"></iframe>'+download+'</div>';
   }
   return '<div class="msg-attachment hc-multi-attachment"><div class="file-link"><i class="fa-solid fa-paperclip" aria-hidden="true"></i><span>'+name+'</span></div>'+download+'</div>';
  }
  function attachmentHTML(m){
   let a=m.attachment||{},expired=m.attachment_deleted_at||m.attachment_expired||a.expired;
   if(expired)return '<div class="attachment-expired"><i class="fa-solid fa-clock-rotate-left"></i><span><strong>Attachment expired.</strong> The file was removed from storage under the administrator’s retention policy. Ask the sender to upload it again if needed.</span></div>';
   let attachments=Array.isArray(m.attachments)?m.attachments:[];
   if(attachments.length){
    let rendered=attachments.map(attachmentItemHTML).filter(Boolean);
    return rendered.length?'<div class="hc-message-attachments">'+rendered.join('')+'</div>':'';
   }
   let rawUrl=m.attachment_url||a.url||'',kind=m.attachment_kind||a.kind||'',mime=m.attachment_mime||a.mime||'',rawName=m.attachment_name||a.name||'Attachment';
   if(!rawUrl)return '';
   let url=esc(rawUrl),name=esc(rawName);
   if(kind==='image'||mime.startsWith('image/'))return `<div class="msg-attachment inline-media hc-image-only"><button type="button" class="hc-image-preview-trigger" data-preview-url="${url}" data-preview-name="${name}" data-preview-kind="image" data-preview-mime="${esc(mime)}" aria-label="View ${name}"><img src="${url}" alt="${name}" loading="eager" decoding="async" referrerpolicy="same-origin"></button></div>`;
   if(kind==='video'||mime.startsWith('video/'))return `<div class="msg-attachment inline-media"><small>Attachment preview · ${name}</small><video src="${url}" controls preload="metadata" playsinline></video></div>`;
   if(mime==='application/pdf'||mime==='text/plain'||mime==='text/csv')return `<div class="msg-attachment inline-media"><small>Attachment preview · ${name}</small><iframe src="${url}" title="${name}" loading="lazy" sandbox style="width:min(100%,520px);height:340px;border:1px solid #e1e5ef;border-radius:9px;background:#fff"></iframe></div>`;
   return `<div class="msg-attachment"><span class="file-link"><i class="fa-solid fa-paperclip"></i>${name} · Preview unavailable</span></div>`;
  }
  function conversationLoadingMarkup(title='Loading conversation',detail='Fetching the conversation and customer context…'){return `<div class="hc-modern-loader hc-ticket-loader" role="status" aria-label="${esc(title)}" aria-live="polite"><span class="hc-loader-orb"><i></i><i></i><i></i></span><strong>${esc(title)}</strong><small>${esc(detail)}</small><div class="hc-loader-skeleton"><i></i><i></i><i></i></div></div>`;}
 function fullMessageTime(value){let raw=String(value||'').trim();if(!raw)return 'Time unavailable';let normalized=raw.indexOf('T')>=0?raw:raw.replace(' ','T');let d=new Date(normalized);if(Number.isNaN(d.getTime()))return raw.replace('T',' ');let months=['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];let day=d.getDate(),suffix=(day===1||day===21||day===31)?'st':(day===2||day===22)?'nd':(day===3||day===23)?'rd':'th';let hour=d.getHours(),ampm=hour>=12?'pm':'am';hour=hour%12||12;let pad=n=>String(n).padStart(2,'0');return months[d.getMonth()]+' '+day+suffix+' '+String(d.getFullYear()).slice(-2)+', '+hour+':'+pad(d.getMinutes())+':'+pad(d.getSeconds())+' '+ampm;}
  function shortMessageTime(value){
   let raw=String(value||'').trim();if(!raw)return '';
   let d=new Date(raw.indexOf('T')>=0?raw:raw.replace(' ','T'));if(Number.isNaN(d.getTime()))return raw.replace('T',' ');
   let months=['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
   let hour=d.getHours(),ampm=hour>=12?'pm':'am';hour=hour%12||12;
   let stamp=d.getDate()+' '+months[d.getMonth()]+(d.getFullYear()!==new Date().getFullYear()?' '+String(d.getFullYear()).slice(-2):'');
   return stamp+' · '+hour+':'+String(d.getMinutes()).padStart(2,'0')+':'+String(d.getSeconds()).padStart(2,'0')+' '+ampm;
  }
 function messageSenderType(m){let type=String(m&&m.sender_type||'').trim().toLowerCase();if(m&&(m.is_system||type==='system'))return 'system';if(m&&(m.is_internal_note||m.is_internal)||type==='internal_note'||type==='private_note'||type==='internal')return 'internal';if(['ai','assistant','bot','chatbot','ai_assistant','ai-assistant'].includes(type)||(m&&String(m.source_type||'').toLowerCase()==='ai'))return 'ai';if(type==='visitor'||type==='customer'||type==='guest'||type==='user')return 'customer';if(type==='agent'||type==='support_agent'||type==='staff')return 'agent';return type||'unknown';}
 function messageGroupKey(m){let type=messageSenderType(m),uid=Number(m&&(m.sender_user_id||m.user_id||m.sender_id)||0),name=String(m&&(m.sender_name||m.name)||'').trim().toLowerCase().replace(/\s+/g,' ');return type+':'+(uid?'id:'+uid:(name?'name:'+name:'unknown'));}
 function messageWithinGroup(a,b){if(!a||!b)return false;let atype=messageSenderType(a),btype=messageSenderType(b);if(atype==='system'||btype==='system'||atype!==btype)return false;let aid=Number(a.sender_user_id||a.user_id||a.sender_id||0),bid=Number(b.sender_user_id||b.user_id||b.sender_id||0),aname=String(a.sender_name||a.name||'').trim().toLowerCase().replace(/\s+/g,' '),bname=String(b.sender_name||b.name||'').trim().toLowerCase().replace(/\s+/g,' ');if(aid&&bid&&aid!==bid)return false;if(!(aid&&bid)&&(!aname||!bname||aname!==bname))return false;let at=Date.parse(String(a.created_at||'').replace(' ','T')),bt=Date.parse(String(b.created_at||'').replace(' ','T'));return Number.isFinite(at)&&Number.isFinite(bt)&&bt>=at&&(bt-at)<=300000;}
 function handoffRead(raw){let lines=String(raw||'').replace(/\r/g,'').split('\n');let out={headline:lines.shift()||'HelpCenter handoff',meta:{},sections:{},counts:[]};let known=['Source conversation','Customer','Transferred by','Transferred at','Handoff reason'];while(lines.length){let line=lines[0]||'';let matched=known.find(k=>line.indexOf(k+':')===0);if(matched){out.meta[matched]=line.slice(matched.length+1).trim();lines.shift();continue;}break;}let headings=['CUSTOMER’S ORIGINAL CONCERN',"CUSTOMER'S ORIGINAL CONCERN",'CONVERSATION BACKGROUND','LATEST CUSTOMER UPDATE','LATEST HUMAN-AGENT UPDATE','EXISTING AI CONVERSATION SUMMARY'];let current='';lines.forEach(line=>{let title=headings.find(h=>line.trim().toUpperCase()===h);if(title){current=title;out.sections[current]=[];return;}if(current)out.sections[current].push(line);else if(line.trim())out.sections['NOTES']=(out.sections['NOTES']||[]).concat([line]);});Object.keys(out.sections).forEach(k=>out.sections[k]=out.sections[k].join('\n').trim());let stats=String(out.sections['CONVERSATION BACKGROUND']||'').match(/Customer messages:\s*(\d+)\s*·\s*AI replies:\s*(\d+)\s*·\s*Human-agent replies:\s*(\d+)\s*·\s*Private notes:\s*(\d+)\s*·\s*System events:\s*(\d+)/i);if(stats)out.counts=[['Customer',stats[1]],['AI replies',stats[2]],['Agent replies',stats[3]],['Private notes',stats[4]],['System events',stats[5]]];if(out.sections['CONVERSATION BACKGROUND'])out.sections['CONVERSATION BACKGROUND']=out.sections['CONVERSATION BACKGROUND'].replace(/^Customer messages:.*\n?/i,'').replace(/The complete imported AI and human-support transcript[\s\S]*$/i,'');return out;}
 function handoffSection(title,icon,body,extra){if(!body)return '';return `<section class="hc-handoff-section ${extra||''}"><h4><i class="fa-solid ${icon}"></i>${esc(title)}</h4><p>${esc(body)}</p></section>`;}
 function handoffAiSections(raw){let value=String(raw||'').replace(/\r/g,'').replace(/This note is private to authorized support agents[\s\S]*$/i,'').trim();if(!value)return '';let re=/(?:^|\s)#{1,4}\s*(Customer(?:’|')s original (?:issue|concern)|Investigation and agent actions|Final resolution and outcome|Outstanding items)\s*[:—-]?\s*/gim,hits=[],m;while((m=re.exec(value))!==null)hits.push({index:m.index,end:re.lastIndex,title:m[1].replace(/\s+/g,' ').trim()});let icon='fa-wand-magic-sparkles';if(!hits.length)return handoffSection('Existing AI conversation summary',icon,value,'is-ai-summary');let html='',intro=value.slice(0,hits[0].index).trim();if(intro)html+=handoffSection('Summary notes',icon,intro,'is-ai-summary');hits.forEach((h,i)=>{let body=value.slice(h.end,i+1<hits.length?hits[i+1].index:value.length).trim();if(body)html+=handoffSection(h.title,icon,body,'is-ai-summary');});return html;}
 function renderHandoffBrief(raw){let d=handoffRead(raw),source=d.meta['Source conversation']||'',customer=d.meta.Customer||'',stats=d.counts.map(x=>`<div class="hc-handoff-stat"><strong>${esc(x[1])}</strong><small>${esc(x[0])}</small></div>`).join('');let meta=[['Customer',customer,'fa-user'],['Transferred by',d.meta['Transferred by']||'—','fa-user-check'],['Transferred at',d.meta['Transferred at']||'—','fa-clock'],['Handoff reason',d.meta['Handoff reason']||'—','fa-arrow-right-arrow-left']].map(x=>`<div class="hc-handoff-meta-item"><small><i class="fa-solid ${x[2]}"></i> ${esc(x[0])}</small><strong>${esc(x[1])}</strong></div>`).join('');let bg=d.sections['CONVERSATION BACKGROUND']||'The original HelpCenter transcript is preserved in the ticket history.';let privacy=(d.sections.NOTES||'This note is private to authorized support agents. It is not sent to the customer. Use the original messages below for the exact wording and chronology.').replace(/^This note is private.*$/gm,'').trim();return `<div class="hc-handoff-card"><header class="hc-handoff-card-head"><div><strong><i class="fa-solid fa-clipboard-check"></i> HelpCenter follow-up summary</strong><small>${esc(source||'Source conversation')} · Internal agent context</small></div><span class="hc-search-kind">Private</span></header><div class="hc-handoff-meta-grid">${meta}</div>${handoffSection('Customer’s original concern','fa-circle-exclamation',d.sections['CUSTOMER’S ORIGINAL CONCERN']||d.sections["CUSTOMER'S ORIGINAL CONCERN"]||'No separate detailed concern was recorded.','is-concern')}<section class="hc-handoff-section"><h4><i class="fa-solid fa-chart-simple"></i> Conversation background</h4><div class="hc-handoff-stats">${stats||''}</div><p style="margin-top:8px">${esc(bg||'Complete transcript retained.')}</p></section><div class="hc-handoff-grid">${handoffSection('Latest customer update','fa-user',d.sections['LATEST CUSTOMER UPDATE']||'No separate customer message was found.')}${handoffSection('Latest human-agent update','fa-headset',d.sections['LATEST HUMAN-AGENT UPDATE']||'No human-agent reply was recorded before handoff.')}</div>${d.sections['EXISTING AI CONVERSATION SUMMARY']?`<div class="hc-handoff-analysis-grid">${handoffAiSections(d.sections['EXISTING AI CONVERSATION SUMMARY'])}</div>`:''}<div class="hc-handoff-privacy"><i class="fa-solid fa-lock"></i> ${esc(privacy||'Internal note only. Never visible to the customer.')}</div></div>`;}
 function messageHTML(m,previous){
  let isAiSummary=m.sender_type==='internal_note'&&String(m.sender_name||'').toLowerCase().indexOf('ai ticket summary')!==-1;
  let senderKind=messageSenderType(m),cls=senderKind==='customer'?'visitor':senderKind==='internal'?'note':senderKind==='ai'?'ai':senderKind==='system'?'system':'agent';
  let name=cls==='ai'?'AI Bot':(m.sender_name||m.sender_type||'Support');
  let nameParts=String(name).trim().split(/\s+/).filter(Boolean);
  let initials=nameParts.slice(0,2).map(part=>part.charAt(0)).join('').toUpperCase()||'?';
  let avatar=cls==='ai'?'<i class="fa-solid fa-robot" aria-hidden="true"></i>':cls==='system'?'<i class="fa-solid fa-circle-info" aria-hidden="true"></i>':cls==='agent'?'<i class="fa-solid fa-headset" aria-hidden="true"></i>':esc(initials);
  let who=cls==='ai'?'<i class="fa-solid fa-robot" aria-hidden="true"></i> <span>AI Bot</span>':esc(name);
  let rawMessageContent=String(m.content||m.message||m.body||m.text||'');
  let content=(cls==='ai'||isAiSummary)?renderMarkdown(isAiSummary?rawMessageContent.replace(/^(?:AI Ticket Summary|AI handover summary):\s*/i,''):rawMessageContent):esc(rawMessageContent).replace(/\n/g,'<br>');
  let grouped=messageWithinGroup(previous,m),key=messageGroupKey(m);
  let userId=Number(m.sender_user_id||m.user_id||m.sender_id||0),internal=senderKind==='internal';
  let role=cls==='visitor'?'Customer':cls==='agent'?'Agent':cls==='ai'?'AI assistant':cls==='note'?'Private note':'System';
  let roleClass=cls==='visitor'?'hck-role-customer':(cls==='note'?'hck-role-internal':'hck-role-admin');
  let hckClass=cls==='visitor'?'hck-admin-msg-customer':(cls==='note'?'hck-admin-msg-internal':(cls==='system'?'hck-admin-msg-system':'hck-admin-msg-admin'));
  let hckSenderType=cls==='visitor'?'customer':(cls==='note'?'internal':(cls==='ai'?'ai':(cls==='system'?'system':'agent')));
  let hckSenderKey=(cls==='visitor'?'customer':(cls==='note'?'internal':(cls==='ai'?'ai':'agent')))+':'+(userId||String(name).trim().toLowerCase());
  let audit=m.is_edited?'<div class="msg-audit"><i class="fa-solid fa-pen"></i> Edited'+(m.edited_by_name?' by '+esc(m.edited_by_name):'')+'</div>':'';
  let noteActions=internal&&m.can_edit_note?'<div class="hc-note-actions hc-thread-note-actions"><button type="button" data-hck-note-edit="'+(Number(m.id)||0)+'"><i class="fa-solid fa-pen"></i> Edit</button><button type="button" data-hck-note-delete="'+(Number(m.id)||0)+'"><i class="fa-solid fa-trash"></i> Delete</button></div>':'';
  let media=attachmentHTML(m),files=media?'<div class="hck-admin-msg-files">'+media+'</div>':'';
  let compactTimestamp=shortMessageTime(m.created_at);
  let dataAttrs=' data-message-key="'+esc(msgKey(m))+'" data-message-id="'+(Number(m.id)||0)+'" data-ticket-sequence="'+(Number(m.ticket_sequence)||0)+'" data-ai-sequence="'+(Number(m.conversation_sequence)||0)+'" data-source-type="'+esc(m.source_type||'ticket')+'" data-source-id="'+(Number(m.source_id)||0)+'" data-client-message-id="'+esc(m.client_message_id||'')+'" data-order-pending="'+(m._hc_pending?'1':'0')+'" data-group-key="'+esc(key)+'" data-created-at="'+esc(m.created_at||'')+'" data-sender-name="'+esc(name)+'" data-sender-type="'+esc(hckSenderType)+'" data-sender-user-id="'+userId+'" data-user-id="'+userId+'" data-is-internal="'+(internal?'1':'0')+'" data-sender-key="'+esc(hckSenderKey)+'"';
  if(m.is_deleted)return '<div class="msg note hck-admin-msg hck-admin-msg-internal is-deleted"'+dataAttrs+'><div class="hck-admin-msg-content"><div class="hck-admin-msg-body hc-agent-bubble"><div class="hc-agent-message-text"><i class="fa-solid fa-trash"></i> Private note deleted'+(m.deleted_by_name?' by '+esc(m.deleted_by_name):'')+' · '+esc(fullMessageTime(m.deleted_at||m.created_at))+'</div></div></div></div>';
  if(cls==='system')return '<div class="msg system hck-admin-system-msg"'+dataAttrs+'><div class="hck-admin-msg-body msg-content"><div class="hck-msg-text msg-text">'+content+'</div></div></div>';
  return '<div class="msg '+cls+' hck-admin-msg '+hckClass+(grouped?' is-grouped':'')+(isAiSummary?' hc-ai-summary-message':'')+(m.is_initial_concern?' initial-concern':'')+'"'+dataAttrs+'><div class="hck-admin-msg-avatar msg-avatar" aria-hidden="true">'+avatar+'</div><div class="hck-admin-msg-content"><div class="hck-admin-msg-head msg-author"><strong>'+who+'</strong><span class="hck-role '+roleClass+' msg-role">'+role+'</span>'+(internal?'<span class="hc-note-label">Internal note</span>':'')+'</div><div class="hck-admin-msg-body hc-agent-bubble">'+(m.is_initial_concern?'<div class="initial-concern-label">ORIGINAL CUSTOMER CONCERN</div>':'')+'<div class="hc-agent-message-text">'+(rawMessageContent.trim()?content:(!media?'<span class="hc-message-unavailable">Message content was not returned by the server.</span>':''))+(compactTimestamp?'<span class="hc-message-meta-time" aria-hidden="true">'+esc(compactTimestamp)+'</span>':'')+'</div>'+files+audit+noteActions+'</div></div></div>';
 }


/**
 * Rebuild sender grouping and gap markers from the ordered, persisted transcript.
 * Rendering paths often start with no previous row (history/realtime); doing this
 * after ordering guarantees the same five-minute grouping on every load path.
 */
function refreshAgentTranscriptGrouping(){
 const box=$('#messages');if(!box)return;
 box.querySelectorAll(':scope > .hc-thread-time-divider').forEach(node=>node.remove());
 const rows=Array.from(box.querySelectorAll(':scope > .msg[data-message-key]'));
 let previous=null;
 rows.forEach(node=>{
  const current={sender_type:node.dataset.senderType||'',sender_user_id:Number(node.dataset.senderUserId||node.dataset.userId||0),sender_name:node.dataset.senderName||'',created_at:node.dataset.createdAt||''};
  const grouped=messageWithinGroup(previous,current);
  node.classList.toggle('is-grouped',grouped);
  previous=current;
 });
}

  // The compact timestamp is presentation metadata, not part of the copied message.
  $('#messages').addEventListener('copy',function(event){
   const selection=window.getSelection();if(!selection||selection.isCollapsed||!selection.rangeCount||!event.clipboardData)return;
   const range=selection.getRangeAt(0),box=$('#messages');if(!box.contains(range.commonAncestorContainer))return;
   const fragment=range.cloneContents();fragment.querySelectorAll?.('.hc-message-meta-time,.hck-msg-time').forEach(node=>node.remove());
   const holder=document.createElement('div');holder.appendChild(fragment);
   const plain=holder.innerText||holder.textContent||'';
   event.clipboardData.setData('text/plain',plain);
   event.clipboardData.setData('text/html',holder.innerHTML);
   event.preventDefault();
  });
  // A failed/expired signed preview should explain itself instead of leaving a blank white tile.
  document.addEventListener('error',function(event){
   const img=event.target;if(!(img instanceof HTMLImageElement)||!img.matches('.hc-image-preview-trigger img'))return;
   const wrap=img.closest('.msg-attachment');if(!wrap||wrap.dataset.previewFailed==='1')return;
   wrap.dataset.previewFailed='1';
   showAgentSystemToast('warning','Attachment preview failed','An image could not be loaded. Use Retry preview or open the attachment again.','attachment-preview:'+String(img.currentSrc||img.src||'').split('?')[0]);
   wrap.innerHTML='<div class="hc-image-preview-error"><i class="fa-regular fa-image" aria-hidden="true"></i><span>Image preview could not be loaded.</span><button type="button" data-hc-retry-image>Retry preview</button></div>';
  },true);
  $('#messages').addEventListener('click',function(event){
   const retry=event.target.closest('[data-hc-retry-image]');if(!retry||!active)return;
   retry.disabled=true;retry.textContent='Reloading…';openTicket(active,false);
  });

 let agentReadObserver=null,agentReadPending=new Set(),agentReadSent=new Set(),agentAiReadPending=new Set(),agentAiReadSent=new Set(),agentReadFlushTimer=null;
 function flushAgentReadAcks(){agentReadFlushTimer=null;if(!active||(!agentReadPending.size&&!agentAiReadPending.size)||document.hidden||!document.hasFocus())return;let ids=Array.from(agentReadPending).slice(0,500),aiIds=Array.from(agentAiReadPending).slice(0,500);post('hc_agent_ack_read',{ticket_id:active,message_ids:ids,ai_message_ids:aiIds}).then(r=>{if(!r.success)throw new Error(r.data?.message||'Read acknowledgement failed');(r.data.acknowledged||[]).forEach(id=>{agentReadPending.delete(Number(id));agentReadSent.add(Number(id));});(r.data.acknowledged_ai||[]).forEach(id=>{agentAiReadPending.delete(Number(id));agentAiReadSent.add(Number(id));});let row=tickets.find(x=>Number(x.id)===Number(active));if(row&&Number(r.data.unread_remaining)===0)row.unread=false;if(agentReadPending.size||agentAiReadPending.size)agentReadFlushTimer=setTimeout(flushAgentReadAcks,1000);}).catch(()=>{if(agentReadPending.size||agentAiReadPending.size)agentReadFlushTimer=setTimeout(flushAgentReadAcks,2500);});}
 function observeAgentReadMessages(){let box=$('#messages');if(!box||!('IntersectionObserver'in window))return;if(!agentReadObserver){agentReadObserver=new IntersectionObserver(entries=>{entries.forEach(entry=>{if(!entry.isIntersecting||entry.intersectionRatio<.6||document.hidden||!document.hasFocus())return;let node=entry.target,ai=node.dataset.sourceType==='ai',id=ai?(Number(node.dataset.sourceId)||0):(Number(node.dataset.messageId)||0);if(!id||node.dataset.senderType!=='visitor'||(ai?(agentAiReadSent.has(id)||agentAiReadPending.has(id)):(agentReadSent.has(id)||agentReadPending.has(id))))return;window.setTimeout(()=>{if(!node.isConnected||document.hidden||!document.hasFocus())return;let rect=node.getBoundingClientRect(),container=box.getBoundingClientRect(),visible=rect.bottom>container.top&&rect.top<container.bottom&&Math.min(rect.bottom,container.bottom)-Math.max(rect.top,container.top)>=Math.min(40,rect.height*.6);if(!visible)return;(ai?agentAiReadPending:agentReadPending).add(id);if(agentReadFlushTimer)clearTimeout(agentReadFlushTimer);agentReadFlushTimer=setTimeout(flushAgentReadAcks,350);},500);});},{root:box,threshold:[.6,.8,1]});}box.querySelectorAll('.msg[data-sender-type="visitor"]').forEach(node=>{let ai=node.dataset.sourceType==='ai',id=ai?(Number(node.dataset.sourceId)||0):(Number(node.dataset.messageId)||0);if(id&&!(ai?agentAiReadSent.has(id):agentReadSent.has(id)))agentReadObserver.observe(node);});}
 window.addEventListener('focus',()=>{observeAgentReadMessages();flushAgentReadAcks();});document.addEventListener('visibilitychange',()=>{if(!document.hidden){observeAgentReadMessages();flushAgentReadAcks();if(liveConversationForceFullQueued&&activeLive&&!active&&!activeHck&&!activeHckOriginConverted)refreshLiveConversation(activeLive,true);}});
 function ensureAgentOlderButton(){let box=$('#messages');if(!box||(!hasOlderMessages&&!hasOlderAiMessages)){ $('#hcAgentLoadOlder')?.remove();return;}let button=$('#hcAgentLoadOlder');if(!button){button=document.createElement('button');button.id='hcAgentLoadOlder';button.type='button';button.className='btn';button.style.cssText='display:block;width:100%;margin:8px 0 12px;padding:9px 12px;font-size:12px';button.addEventListener('click',loadOlderAgentMessages);box.parentNode.insertBefore(button,box);}button.disabled=loadingOlderMessages;button.textContent=loadingOlderMessages?'Loading older messages…':'Load older messages';}
 async function loadOlderAgentMessages(){if(loadingOlderMessages||!active||(!hasOlderMessages&&!hasOlderAiMessages))return;loadingOlderMessages=true;ensureAgentOlderButton();let box=$('#messages'),oldHeight=box.scrollHeight,oldTop=box.scrollTop,firstHuman=box.querySelector('.msg[data-source-type="ticket"][data-ticket-sequence]'),firstAi=box.querySelector('.msg[data-source-type="ai"][data-ai-sequence]'),beforeSequence=firstHuman?Number(firstHuman.dataset.ticketSequence)||0:0,aiBeforeSequence=firstAi?Number(firstAi.dataset.aiSequence)||0:0;try{let r=await post('hc_agent_ticket',{ticket_id:active,before_sequence:hasOlderMessages?beforeSequence:0,ai_before_sequence:hasOlderAiMessages?aiBeforeSequence:0});if(!r.success)throw new Error(r.data?.message||'Could not load older messages');let rows=Array.isArray(r.data.messages)?r.data.messages:[];for(let i=rows.length-1;i>=0;i--){let message=rows[i],key=msgKey(message);if(known.has(key))continue;known.add(key);box.insertAdjacentHTML('afterbegin',messageHTML(message,null));}refreshAgentTranscriptGrouping();let timelineMap=new Map();rows.concat(activityTimelineRows||[]).forEach(message=>timelineMap.set(msgKey(message),message));activityTimelineRows=Array.from(timelineMap.values()).sort(compareAgentMessages);renderTicketActivity(activityTimelineRows);box.scrollTop=oldTop+(box.scrollHeight-oldHeight);hasOlderMessages=!!r.data.has_older_messages;hasOlderAiMessages=!!r.data.has_older_ai_messages;olderBefore=Number(r.data.next_before_sequence)||0;olderAiBefore=Number(r.data.next_ai_before_sequence)||0;observeAgentReadMessages();}catch(error){notifyAgent('History could not be loaded',error.message||'Please try again.',active,'history-error:'+active);}finally{loadingOlderMessages=false;ensureAgentOlderButton();}}
 function compareAgentMessages(a,b){function rank(m){let type=String(m&&m.source_type||''),key=String(m&&m.message_key||'');if(m&&(type==='ai'||key.indexOf('ai:')===0))return 0;if(m&&(m.is_initial_concern||type==='initial_concern'||key.indexOf('initial-concern:')===0||key.indexOf('hcissue:')===0))return 1;return 2;}let ar=rank(a),br=rank(b),as=ar===0?Number(a&&a.conversation_sequence||0):Number(a&&a.ticket_sequence||0),bs=br===0?Number(b&&b.conversation_sequence||0):Number(b&&b.ticket_sequence||0);if(ar===br&&as>0&&bs>0&&as!==bs)return as-bs;let at=String(a&&a.created_at||''),bt=String(b&&b.created_at||'');if(at!==bt)return at<bt?-1:1;if(ar!==br)return ar-br;if(as!==bs&&(as>0||bs>0))return as>0&&bs>0?as-bs:(as>0?-1:1);let ai=Number(a&&(a.source_id||a.id)||0)||0,bi=Number(b&&(b.source_id||b.id)||0)||0;return ai===bi?String(a&&a.message_key||'').localeCompare(String(b&&b.message_key||'')):ai-bi;}
 function appendUnique(rows,initial){
  let added=0,box=$('#messages');if(!box)return 0;
  const wasNearBottom=box.scrollHeight-box.scrollTop-box.clientHeight<120;
  const anchor=Array.from(box.querySelectorAll(':scope > .msg')).find(node=>node.getBoundingClientRect().bottom>box.getBoundingClientRect().top);
  const anchorTop=anchor?anchor.getBoundingClientRect().top:0,oldScrollTop=box.scrollTop;
  const nodeData=node=>({
   id:Number(node.dataset.messageId)||0,
   source_id:Number(node.dataset.sourceId)||0,
   source_type:node.dataset.sourceType||'ticket',
   ticket_sequence:Number(node.dataset.ticketSequence)||0,
   conversation_sequence:Number(node.dataset.aiSequence)||0,
   sender_type:node.dataset.senderType||'',
   created_at:node.dataset.createdAt||'9999-12-31 23:59:59',
   message_key:node.dataset.messageKey||'',
   _hc_pending:node.dataset.orderPending==='1'
  });
  const reorder=()=>{
   const nodes=Array.from(box.querySelectorAll(':scope > .msg'));
   const committed=nodes.filter(node=>node.dataset.orderPending!=='1');
   const pending=nodes.filter(node=>node.dataset.orderPending==='1');
   committed.sort((a,b)=>compareAgentMessages(nodeData(a),nodeData(b)));
   committed.concat(pending).forEach(node=>box.appendChild(node));
  };
  (rows||[]).forEach(m=>{
   let key=msgKey(m),id=Number(m.id)||0,clientKey=m.client_message_id?'client:'+String(m.client_message_id):'';
   let node=box.querySelector('[data-message-key="'+CSS.escape(key)+'"]');
   if(!node&&m.client_message_id)node=box.querySelector('[data-client-message-id="'+CSS.escape(String(m.client_message_id))+'"]');
   if(!node&&id>0&&clientKey)node=box.querySelector('[data-message-key="'+CSS.escape(clientKey)+'"]');
   if(node){
    if(id>0){known.delete(clientKey);known.add(key);let wrap=document.createElement('div');wrap.innerHTML=messageHTML(m,null);let replacement=wrap.firstElementChild;if(replacement)node.replaceWith(replacement);}
    else if(m.client_message_id&&m.source_type!=='ai'){
     // A zero-ID relay is not committed yet. Keep its existing bubble at the
     // bottom until the ordered ticket endpoint supplies its durable sequence.
     node.dataset.orderPending='1';box.appendChild(node);
    }
    return;
   }
   if(known.has(key))return;
   known.add(key);
   const renderRow=(!id&&m.client_message_id&&m.source_type!=='ai')?Object.assign({},m,{_hc_pending:true}):m;
   box.insertAdjacentHTML('beforeend',messageHTML(renderRow,null));added++;
  });
  if(added||(rows||[]).some(m=>m&&Number(m.id)>0))reorder();
  refreshAgentTranscriptGrouping();
  if(!initial&&!wasNearBottom&&anchor&&anchor.isConnected){box.scrollTop=oldScrollTop+(anchor.getBoundingClientRect().top-anchorTop);}
  if(initial||(added&&wasNearBottom)){
   let jump=()=>{box.scrollTop=box.scrollHeight};
   requestAnimationFrame(()=>{jump();requestAnimationFrame(jump)});
   setTimeout(jump,180);
  }
  observeAgentReadMessages();return added;
 }
 function renderCustomerHistory(h){
  let box=$('#customerHistory');if(!box)return;h=h||{};let tickets=h.tickets||[],convs=h.conversations||[];
  let html='<div class="customer-history-summary"><strong>'+(Number(h.ticket_count)||tickets.length)+'</strong> tickets <span>·</span> <strong>'+(Number(h.conversation_count)||convs.length)+'</strong> HelpCenter conversations</div>';
  function renderGroup(title,items,type){if(!items.length)return '';let groupIcon=type==='tickets'?'fa-ticket':'fa-comments';let out='<section class="hc-history-group" data-history-group="'+type+'"><div class="history-group-title"><i class="fa-solid '+groupIcon+'"></i> '+title+' <span class="hc-history-count">'+items.length+'</span></div><div class="hc-history-items">';items.forEach(x=>{let url='',titleText='',meta='',status=x.status||'Unknown';if(type==='tickets'){url='#';titleText=(x.subject||'Support ticket');meta='#'+Number(x.id)+' · '+(String(x.source||'').indexOf('helpcenter')===0?'HelpCenter':'Ticket Center')+' · '+(x.category||'Uncategorised')+' · '+(x.agent||'Unassigned')+' · Updated '+(x.updated_at||x.created_at||'');}else{let u=new URL(window.location.href);u.searchParams.set('tab','all');u.searchParams.set('ticket',String(x.id));url=u.toString();titleText=(x.title||x.subject||'Support conversation');meta='#'+Number(x.id)+' · '+(x.agent||'Unassigned')+' · '+(x.updated_at||x.created_at||'');}out+=type==='tickets'?'<button type="button" class="history-item hc-history-card hc-history-ticket-card" data-history-card data-hck-ticket="'+Number(x.id)+'"><span class="hc-history-kind-icon ticket-kind"><i class="fa-solid fa-ticket"></i></span><span class="hc-history-card-main"><strong>'+esc(titleText)+'</strong><small><i class="fa-solid fa-hashtag"></i> '+esc(meta)+'</small></span><em class="hc-history-status">'+esc(status)+'</em></button>':'<a class="history-item hc-history-card hc-history-conversation-card" data-history-card href="'+esc(url)+'"><span class="hc-history-kind-icon conversation-kind"><i class="fa-solid fa-comments"></i></span><span class="hc-history-card-main"><strong>'+(titleText?esc(titleText):'<span class="hc-title-pending"><i class="fa-solid fa-wand-magic-sparkles"></i> Preparing title…</span>')+'</strong><small><i class="fa-solid fa-hashtag"></i> '+esc(meta)+'</small></span><em class="hc-history-status">'+esc(status)+'</em></a>';});out+='</div>';if(items.length>10)out+='<button type="button" class="hc-history-more" data-history-more="'+type+'" data-shown="10">Load 10 more <span>('+Math.min(10,items.length-10)+' available)</span></button>';return out+'</section>';}
  html+=renderGroup('Tickets',tickets,'tickets')+renderGroup('HelpCenter conversations',convs,'conversations');if(!tickets.length&&!convs.length)html+='<small class="muted">No previous support records were found for this customer.</small>';box.innerHTML=html;box.querySelectorAll('[data-history-group]').forEach(group=>group.querySelectorAll('[data-history-card]').forEach((card,i)=>{if(i>=10)card.hidden=true;}));
 }
 $('#customerHistory')?.addEventListener('click',function(e){let btn=e.target.closest('[data-history-more]');if(!btn)return;let group=btn.closest('[data-history-group]');if(!group)return;let shown=Number(btn.dataset.shown)||10,next=shown+10,cards=group.querySelectorAll('[data-history-card]');cards.forEach((card,i)=>{if(i<next)card.hidden=false;});btn.dataset.shown=String(next);let remaining=Math.max(0,cards.length-next);if(!remaining)btn.remove();else btn.innerHTML='Load 10 more <span>('+Math.min(10,remaining)+' available)</span>';});

 function resetTicketDetailsForLoading(id){
  const receipt=$('#handoffBanner');if(receipt){receipt.hidden=true;receipt.removeAttribute('data-ticket-id');}
  // Clear every customer/ticket-specific field immediately. Never leave the previous
  // customer's details visible while a new ticket request is in flight.
  const set=(selector,value)=>{let el=$(selector);if(el)el.textContent=value;};
  set('#ticketTitle','Loading ticket #'+id);set('#ticketMeta','Loading customer and conversation details…');
  ['#detailName','#detailEmail','#detailPhone','#contextCustomerName','#contextCustomerEmail','#detailStatus','#detailAssignedTo','#detailAssignedToAdditional'].forEach(sel=>set(sel,'Loading…'));set('#detailId','#'+id);
  set('#detailIssue','Loading original customer concern…');set('#detailPriority','—');set('#agentSlaLabel','Loading SLA…');set('#agentSlaDetail','Retrieving ticket service-level information…');
  const htmlDefaults={'#customerHistory':'<span class=\"muted\">Loading customer history…</span>','#detailAttachments':'<span class=\"muted\">Loading attachments…</span>','#summarySide':'<span class=\"muted\">Loading AI summary…</span>','#ticketActivity':'<div class=\"muted\">Loading timeline…</div>','#privateNotesList':'<div class=\"muted\">Loading private notes…</div>','#sideConversationList':'<div class=\"muted\">Loading side conversations…</div>'};
  Object.entries(htmlDefaults).forEach(([sel,html])=>{let el=$(sel);if(el)el.innerHTML=html;});
  set('#contextAvatar','…');
  setAssignmentControlsEnabled(false);
  // Do not leave the previous ticket's composer visible while a new ticket loads.
  const composer=$('#composer');if(composer)composer.classList.add('hidden');
  ['#prioritySelect','#ticketStatusSelect','#subStatusSelect','#ticketTagsInput','#saveTicketMeta','#editCustomer','#editCustomerInline','#composeEmail','#newSideConversation','#openInternalNoteModal','#generateSummary'].forEach(sel=>{let el=$(sel);if(el)el.disabled=true;});
  if($('#prioritySelect'))$('#prioritySelect').value='normal';if($('#ticketStatusSelect'))$('#ticketStatusSelect').value='active';if($('#subStatusSelect'))$('#subStatusSelect').value='';if($('#ticketTagsInput'))$('#ticketTagsInput').value='';
  $('#editTicketTitle').hidden=true;$('#claim').hidden=true;$('#claim').disabled=true;$('#claim').dataset.canClaim='0';$('#claim').dataset.ticketId='';$('#close').hidden=true;$('#closedBanner').classList.add('hidden');
  let assignSearch=$('#assignAgentSearch');if(assignSearch)assignSearch.value='';
  let assign=$('#assignAgent');if(assign){assign.innerHTML='<option value=\"0\">Loading agents…</option>';assign.disabled=true;}
  let convert=$('#convertLiveStatus');if(convert){convert.innerHTML='';convert.hidden=true;convert.classList.remove('is-visible');}
  $('#hcLiveSupportInfoCard').hidden=true;$('#handoffBanner').hidden=true;$('#hckHandoffBrief').hidden=true;$('#hckHandoffBriefBody').textContent='';
 }
 async function openTicket(id,incremental=false){id=Number(id)||0;if(!id)return;if(activeHck&&incremental)return;if(!incremental){stopHelpCenterAgentTyping();stopHckAgentTyping();setHelpCenterCustomerTypingIndicator(false,active);setHckCustomerTypingIndicator(false,activeHck);}if(!incremental){if(liveConversationTimer)clearInterval(liveConversationTimer);liveConversationTimer=null;if(hckPreviousTimer)clearInterval(hckPreviousTimer);hckPreviousTimer=null;clearStagedAgentFiles();activeHck=0;$('#hckHandoffBrief').hidden=true;$('#hckHandoffBriefBody').textContent='';if(layout.classList.contains('home-mode')){homeTab=tab==='closed'?'closed':'assigned';}$('#sideTitle').textContent=tab==='closed'?'Closed by Me':(tab==='created'?'Created by Me':'Assigned to Me');$('#sideSubtitle').textContent=tab==='closed'?'Conversations closed by you':(tab==='created'?'HCK follow-up tickets you created':'Your active conversations');document.querySelectorAll('.tab').forEach(x=>x.classList.toggle('active',x.dataset.tab===tab));layout.classList.remove('home-mode','inbox-open');layout.classList.add('ticket-mode');$('#homeOverview').style.display='none';}if(pollBusy&&incremental){ticketRefreshQueued=true;return;}if(!incremental){if(window.matchMedia('(min-width: 1121px)').matches){layout.classList.remove('details-collapsed');$('#toggleDetails')?.setAttribute('aria-expanded','true');}else{layout.classList.remove('details-open');$('#toggleDetails')?.setAttribute('aria-expanded','false');}}const seq=++requestSeq;if(!incremental){$('#hcLiveSupportInfoCard').hidden=true;activeLive=0;activeHckOriginConverted=false;$('#handoffBanner').hidden=true;$('#workspace').classList.remove('hc-followup-created');$('#convertLiveToHck').hidden=true;$('#convertLiveToHck').disabled=false;$('#convertLiveToHck').innerHTML='<i class="fa-solid fa-ticket" aria-hidden="true"></i><span>Create follow-up ticket</span>';after=0;aiAfter=0;afterSequence=0;aiAfterSequence=0;olderBefore=0;olderAiBefore=0;hasOlderMessages=false;hasOlderAiMessages=false;loadingOlderMessages=false;active=id;syncSelectedTicketCard(id);activityTimelineRows=[];$('#hcAgentLoadOlder')?.remove();liveAfter=0;liveAiAfter=0;resetTicketDetailsForLoading(id);ticketServerReadyId=0;ticketReadyPublishedId=0;connectTicketRealtime(id).catch(error=>console.warn('[HelpCenter Ably] Ticket connection initialization failed; the send path will retry readiness.',error));known.clear();agentReadPending.clear();agentReadSent.clear();agentAiReadPending.clear();agentAiReadSent.clear();if(agentReadObserver)agentReadObserver.disconnect();let u=agentRouteUrl({ticket:id});if(tab==='closed')u.searchParams.set('tab','closed');history.replaceState({ticket:id,tab:tab},'',u);$('#messages').innerHTML=conversationLoadingMarkup('Loading conversation','Fetching the conversation, latest replies and customer context…');$('#replyText').disabled=true;$('#composer').classList.add('hc-composer-loading');}pollBusy=true;$('#blank').classList.add('hidden');$('#workspace').classList.remove('hidden');layout.classList.add('open','ticket-mode');try{let r=await post('hc_agent_ticket',{ticket_id:id,after_id:incremental?after:0,ai_after_id:incremental?aiAfter:0,after_sequence:incremental?afterSequence:0,ai_after_sequence:incremental?aiAfterSequence:0,search:searchMode?1:0,view_all:(tab==='all'||searchMode||!!(tickets.find(x=>Number(x.id)===Number(id))||{}).view_only)?1:0,initial_latest:!incremental?1:0});searchMode=false;if(seq!==requestSeq)return;if(!r.success){if(incremental)return;$('#replyText').disabled=true;$('#composer').classList.add('hidden');$('#composer').classList.remove('hc-composer-loading');$('#close').hidden=true;$('#messages').innerHTML='<div class="empty"><p>'+esc(r.data?.message||'Unable to open ticket')+'</p><button class="btn" type="button" id="retryTicketLoad">Retry loading</button></div>';$('#retryTicketLoad')?.addEventListener('click',()=>openTicket(id,false));return;}let d=r.data;if(!d||!d.ticket||Number(d.ticket.id)!==Number(id)){throw new Error('The ticket details response was incomplete. Refresh the inbox and open the ticket again.');}if(d.can_handle&&!isAgentQueueReadOnly('helpcenter')){ticketServerReadyId=Number(id);publishAgentReady(id);}d.messages=Array.isArray(d.messages)?d.messages:[];d.messages.sort(compareAgentMessages);if(!incremental){hasOlderMessages=!!d.has_older_messages;hasOlderAiMessages=!!d.has_older_ai_messages;olderBefore=Number(d.next_before_sequence)||0;olderAiBefore=Number(d.next_ai_before_sequence)||0;}const queueReadOnly=isAgentQueueReadOnly('helpcenter');$('#replyText').disabled=!d.can_handle||queueReadOnly;$('#composer').classList.toggle('hidden',!d.can_handle||queueReadOnly);$('#close').hidden=!d.can_handle||queueReadOnly;$('#composer').classList.remove('hc-composer-loading');if(d.sla)paintAgentSla(d.sla);if(!incremental)setComposerMode('reply');syncAgentQueueReadOnly();let inboxItem=tickets.find(x=>Number(x.id)===Number(id));let linkedLive=!!(inboxItem&&inboxItem.has_live);
 // The issue column is the authoritative copy of the customer's original handoff concern.
 // Always reconcile it into the visible transcript; do not rely on the message-table row existing.
 if(!incremental&&d&&d.ticket){
  const original=String(d.ticket.issue||'').trim();
  const norm=v=>String(v||'').replace(/<[^>]*>/g,' ').replace(/\s+/g,' ').trim().toLocaleLowerCase();
  if(original){
   const key=norm(original);let match=(d.messages||[]).find(m=>m.sender_type==='visitor'&&(norm(m.content)===key||norm(m.content).startsWith(key)));
   if(match){match.is_initial_concern=true;match.message_key=match.message_key||('initial-concern:'+Number(id));}
   else {d.messages=d.messages||[];d.messages.push({id:-Math.abs(Number(id)),message_key:'initial-concern:'+Number(id),source_type:'initial_concern',sender_type:'visitor',sender_name:d.ticket.visitor_name||'Customer',content:original,created_at:d.ticket.created_at||inboxItem?.created_at||(d.messages||[]).map(m=>String(m.created_at||'')).filter(Boolean).sort().slice(-1)[0]||'',is_initial_concern:true});}
   d.messages.sort(compareAgentMessages);
  }
 }
if(linkedLive&&!incremental){try{let liveResponse=await post('hc_agent_live_ticket',{conversation_id:id});if(seq!==requestSeq||Number(active)!==Number(id))return;if(liveResponse.success&&Array.isArray(liveResponse.data.messages)){liveAfter=Math.max(liveAfter,Number(liveResponse.data.last_sequence)||0);liveAiAfter=Math.max(liveAiAfter,Number(liveResponse.data.last_ai_sequence)||0);let merged=new Map();(d.messages||[]).forEach(m=>merged.set(msgKey(m),m));liveResponse.data.messages.forEach(m=>{let key=msgKey(m);if(!m.message_key)m.message_key=key;let existing=merged.get(key);if(existing){merged.set(key,Object.assign({},m,existing));}else merged.set(key,m);});d.messages=Array.from(merged.values()).sort(compareAgentMessages);}}catch(liveErr){console.warn('Could not merge complete live transcript; standard ticket transcript retained.',liveErr);}}activeLive=linkedLive?Number(id):0;if(!linkedLive){liveAfter=0;liveAiAfter=0;}$('#hcLiveSupportInfoCard').hidden=!linkedLive;configureLiveConversationFallback();$('#convertLiveToHck').hidden=!linkedLive;$('#convertLiveToHck').disabled=!linkedLive;$('#convertLiveToHck').innerHTML='<i class="fa-solid fa-ticket" aria-hidden="true"></i><span>Create follow-up ticket</span>';$('#workspace').classList.remove('hc-followup-created');$('#convertLiveStatus').innerHTML='';$('#convertLiveStatus').hidden=true;$('#convertLiveStatus').classList.remove('is-visible');after=Math.max(after,Number(d.last_id)||0);aiAfter=Math.max(aiAfter,Number(d.last_ai_id)||0);afterSequence=Math.max(afterSequence,Number(d.last_sequence)||0);aiAfterSequence=Math.max(aiAfterSequence,Number(d.last_ai_sequence)||0);$('#editTicketTitle').hidden=false;$('#ticketTitle').textContent=d.ticket.title||('Preparing title… · #'+d.ticket.id);$('#ticketMeta').textContent='#'+d.ticket.id+' · '+(d.ticket.visitor_name||'Customer')+' · '+(d.ticket.visitor_email||'No email')+' · '+d.ticket.status;if(Array.isArray(d.agents)){assignmentAgents=d.agents;renderAssignmentAgents(d.ticket.assigned_agent_id||0);}$('#detailAssignedTo').textContent=d.ticket.assigned_agent_name||(assignmentAgents.find(a=>Number(a.id)===Number(d.ticket.assigned_agent_id))||{}).name||(Number(d.ticket.assigned_agent_id)?'Assigned agent':'Unassigned');if($('#detailAssignedToAdditional'))$('#detailAssignedToAdditional').textContent=$('#detailAssignedTo').textContent;/* Assignment controls are enabled after the response's can_assign permission is applied. */if($('#summarySide'))$('#summarySide').innerHTML=d.ticket.ai_summary?'<article class="hc-ai-summary-card"><div class="hc-ai-summary-card-head"><i class="fa-solid fa-wand-magic-sparkles"></i> Final conversation summary</div><div class="hc-ai-summary-content">'+renderMarkdown(d.ticket.ai_summary)+'</div></article>':'No summary generated yet.';$('#detailName').textContent=d.ticket.visitor_name||'—';$('#detailEmail').textContent=d.ticket.visitor_email||'—';if(typeof d.ticket.customer_phone!=='undefined')$('#detailPhone').textContent=d.ticket.customer_phone||'Not available';$('#detailId').textContent='#'+d.ticket.id;$('#detailPriority').innerHTML='<span class="priority">'+esc(d.ticket.priority||'normal')+'</span>';if($('#prioritySelect'))$('#prioritySelect').value=['low','normal','high','urgent'].includes(String(d.ticket.priority||'normal').toLowerCase())?String(d.ticket.priority||'normal').toLowerCase():'normal';if($('#ticketStatusSelect'))$('#ticketStatusSelect').value=['active','waiting_customer'].includes(String(d.ticket.status||'').toLowerCase())?String(d.ticket.status).toLowerCase():'active';$('#detailStatus').textContent=d.ticket.status||'—';$('#detailIssue').textContent=d.ticket.issue||'No issue description provided.';if(typeof d.customer_history!=='undefined')renderCustomerHistory(d.customer_history);let rows=d.messages||[];let added=0;if(!incremental){activityTimelineRows=rows.slice();$('#messages').innerHTML='';added=appendUnique(rows,true);ensureAgentOlderButton();}else{activityTimelineRows=activityTimelineRows.concat(rows);let activitySeen=new Set();activityTimelineRows=activityTimelineRows.filter(m=>{let k=msgKey(m);if(activitySeen.has(k))return false;activitySeen.add(k);return true;});}renderTicketActivity(activityTimelineRows);if(incremental){let nearBottom=$('#messages').scrollHeight-$('#messages').scrollTop-$('#messages').clientHeight<100;added=appendUnique(rows,false);if(nearBottom&&added)$('#messages').scrollTop=$('#messages').scrollHeight;let incomingCustomer=rows.filter(m=>m.sender_type==='visitor');if(added&&incomingCustomer.length){let last=incomingCustomer[incomingCustomer.length-1];notifyAgent('New customer message','#'+id+' · '+String(last.content||'New message received').replace(/\s+/g,' ').slice(0,115),id,'message:'+id+':'+msgKey(last));}}if(!incremental){requestAnimationFrame(()=>$('#messages').scrollTop=$('#messages').scrollHeight);setTimeout(()=>$('#messages').scrollTop=$('#messages').scrollHeight,250);$('#messages').querySelectorAll('img').forEach(img=>{if(!img.complete)img.addEventListener('load',()=>$('#messages').scrollTop=$('#messages').scrollHeight,{once:true})});}
 let at=rows.filter(m=>m.attachment_url||m.attachment_expired||m.attachment_deleted_at||(m.attachment&&m.attachment.url));$('#detailAttachments').innerHTML=at.length?at.map(m=>attachmentHTML(m)).join(''):'<span class="muted">No attachments</span>';$('#contextCustomerName').textContent=d.ticket.visitor_name||'Customer';$('#contextCustomerEmail').textContent=d.ticket.visitor_email||'No email on file';$('#contextAvatar').textContent=(d.ticket.visitor_name||'C').trim().charAt(0).toUpperCase();if(!incremental)loadWorkspaceExtras(active,rows,d.ticket);let closed=d.ticket.status==='closed'||d.ticket.status==='archived';let canHandle=!!d.can_handle;['prioritySelect','ticketStatusSelect','subStatusSelect','ticketTagsInput','saveTicketMeta','editCustomer','editCustomerInline','composeEmail','newSideConversation','openInternalNoteModal'].forEach(id=>{let el=$('#'+id);if(el)el.disabled=!canHandle;});$('#closedBanner').classList.toggle('hidden',canHandle);$('#closedBanner').textContent=canHandle?'':(closed?'This ticket is closed and available for historical viewing.':(d.ticket.status==='converted'?'This conversation was transferred to an HCK ticket and is now read-only.':'This ticket is assigned to another agent. You can view its history, but only the assigned agent can reply or change its status.'));const canReopen = d.ticket.status==='closed' && tab==='closed' && Number(d.ticket.closed_by_agent_id||0)===Number(HCAG.currentUserId||0);
  $('#claim').dataset.ticketId=String(id);$('#claim').dataset.canClaim=canReopen?'1':'0';$('#claim').hidden=!canReopen;$('#claim').disabled=!canReopen;
  $('#claim').innerHTML=canReopen?'<i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Reopen ticket':'<i class="fa-solid fa-hand" aria-hidden="true"></i> Claim ticket';
  $('#claim').setAttribute('aria-label',canReopen?'Reopen your closed ticket':'Claim ticket');
  $('#claim').title=canReopen?'Reopen this ticket you closed':'Claim unassigned ticket';$('#close').hidden=!canHandle;$('#composer').classList.toggle('hidden',!canHandle);const canAssign=Object.prototype.hasOwnProperty.call(d,'can_assign')?!!d.can_assign:canHandle;setAssignmentControlsEnabled(canAssign);if($('#generateSummary'))$('#generateSummary').disabled=!canHandle;
 }catch(e){if(!incremental){$('#replyText').disabled=true;$('#composer').classList.add('hidden');$('#composer').classList.remove('hc-composer-loading');$('#close').hidden=true;$('#messages').innerHTML='<div class="empty"><p>'+esc(e.message||'Could not load this conversation. Please retry.')+'</p><button class="btn" type="button" id="retryTicketLoad">Retry loading</button></div>';$('#retryTicketLoad')?.addEventListener('click',()=>openTicket(id,false));}}finally{if(seq===requestSeq){pollBusy=false;if(ticketRefreshQueued&&active){const forceFull=ticketRefreshForceFull;ticketRefreshQueued=false;ticketRefreshForceFull=false;window.setTimeout(()=>{if(active&&!pollBusy)openTicket(active,!forceFull)},0);}}}}
 async function openLiveTicket(id){$('#hcAgentLoadOlder')?.remove();hasOlderMessages=false;hasOlderAiMessages=false;if(liveConversationTimer)clearInterval(liveConversationTimer);liveConversationTimer=null;$('#hckHandoffBrief').hidden=true;$('#hckHandoffBriefBody').textContent='';$('#handoffBanner').hidden=true;$('#workspace').classList.remove('hc-followup-created');$('#convertLiveToHck').hidden=true;$('#convertLiveToHck').disabled=false;$('#convertLiveToHck').innerHTML='<i class="fa-solid fa-ticket" aria-hidden="true"></i><span>Create follow-up ticket</span>';activeLive=Number(id)||0;active=0;syncSelectedTicketCard(0);liveConversationRefreshQueued=false;liveConversationForceFullQueued=false;activityTimelineRows=[];known.clear();after=0;aiAfter=0;liveAfter=0;liveAiAfter=0;requestSeq++;if(!activeLive)return;if(window.matchMedia('(min-width: 1121px)').matches){layout.classList.remove('details-collapsed');$('#toggleDetails')?.setAttribute('aria-expanded','true');}else{layout.classList.remove('details-open');$('#toggleDetails')?.setAttribute('aria-expanded','false');}layout.classList.add('open');$('#blank').classList.add('hidden');$('#workspace').classList.remove('hidden');$('#messages').innerHTML=conversationLoadingMarkup('Loading live conversation','Restoring the live chat history and attachments…');$('#ticketTitle').textContent='Live conversation #'+activeLive;$('#editTicketTitle').hidden=true;$('#ticketMeta').textContent='HelpCenter human support · Read and convert';$('#composer').classList.remove('hidden');$('#composer').removeAttribute('aria-hidden');$('#claim').hidden=true;$('#close').hidden=false;$('#closedBanner').classList.add('hidden');if($('#generateSummary'))$('#generateSummary').disabled=false;try{let r=await post('hc_agent_live_ticket',{conversation_id:activeLive});if(!r.success)throw new Error(r.data?.message||'Could not load live conversation');let d=r.data,t=d.ticket;liveAfter=Number(d.last_sequence)||0;liveAiAfter=Number(d.last_ai_sequence)||0;paintAgentSla(d.sla);setComposerMode('reply');crmContextTab('details');crmPrivateNotes=[];crmSideRows=[];renderPrivateNotes();renderSideRows();
 // Defensive client reconciliation for legacy live-conversation rows.
 const liveIssue=String(t.issue||'').trim();
 const liveNorm=v=>String(v||'').replace(/<[^>]*>/g,' ').replace(/\s+/g,' ').trim().toLocaleLowerCase();
 if(liveIssue){let first=(d.messages||[]).find(m=>m.sender_type==='visitor'&&(liveNorm(m.content)===liveNorm(liveIssue)||liveNorm(m.content).startsWith(liveNorm(liveIssue))));if(first)first.is_initial_concern=true;else{d.messages=d.messages||[];d.messages.push({id:-Math.abs(Number(id)),message_key:'initial-concern:'+Number(id),sender_type:'visitor',sender_name:t.visitor_name||'Customer',content:liveIssue,created_at:t.created_at||(d.messages||[]).map(m=>String(m.created_at||'')).filter(Boolean).sort().slice(-1)[0]||'',is_initial_concern:true});}}
 $('#detailName').textContent=t.visitor_name||'—';$('#detailEmail').textContent=t.visitor_email||'—';$('#detailPhone').textContent=t.customer_phone||'Not available';$('#contextCustomerName').textContent=t.visitor_name||'Customer';$('#contextCustomerEmail').textContent=t.visitor_email||'No email on file';$('#contextAvatar').textContent=(t.visitor_name||'C').trim().charAt(0).toUpperCase();$('#detailId').textContent='#'+t.id;$('#detailPriority').innerHTML='<span class="priority">'+esc(t.priority||'normal')+'</span>';$('#detailStatus').textContent=t.status||'—';['prioritySelect','ticketStatusSelect','subStatusSelect','ticketTagsInput','saveTicketMeta','editCustomer','editCustomerInline','composeEmail','newSideConversation','openInternalNoteModal','assignTicket','assignAgent','assignAgentSearch','attach','generateSummary'].forEach(id=>{let el=$('#'+id);if(el)el.disabled=false;});if($('#prioritySelect'))$('#prioritySelect').value=['low','normal','high','urgent'].includes(String(t.priority||'').toLowerCase())?String(t.priority).toLowerCase():'normal';if($('#ticketStatusSelect'))$('#ticketStatusSelect').value=['active','waiting_customer'].includes(String(t.status||''))?String(t.status):'active';if(typeof renderAssignmentAgents==='function')renderAssignmentAgents(Number(t.assigned_agent_id)||0);$('#detailAssignedTo').textContent=t.assigned_agent_name||'Assigned agent';$('#detailIssue').textContent=t.issue||'No issue description provided.';renderCustomerHistory(d.customer_history);await loadWorkspaceExtras(activeLive,d.messages||[],t);$('#convertLiveToHck').hidden=false;$('#convertLiveToHck').disabled=false;$('#convertLiveStatus').innerHTML='<div class="hc-live-info-title"><i class="fa-solid fa-arrow-right-arrow-left"></i><span>Conversation handoff</span></div><p>Transfer the complete chat and attachments to an HCK ticket. The original conversation will then become read-only.</p>';$('#convertLiveStatus').hidden=false;$('#convertLiveStatus').classList.add('is-visible');activityTimelineRows=(d.messages||[]).slice();renderTicketActivity(activityTimelineRows);let liveFiles=(d.messages||[]).filter(m=>m.attachment_path&&m.attachment_name);$('#detailAttachments').innerHTML=liveFiles.length?liveFiles.map(m=>'<div class="detail-row"><span><i class="fa-solid fa-paperclip"></i> '+esc(m.attachment_name)+'</span><small>'+esc(m.attachment_mime||'Attachment')+'</small></div>').join(''):'<span class="muted">No attachments. The full transcript will be transferred.</span>'; $('#summarySide').textContent='Live conversation transcript';$('#messages').innerHTML='';(d.messages||[]).sort(compareAgentMessages).forEach(m=>{let who=m.sender_type==='visitor'?'visitor':(m.sender_type==='ai'?'ai':(m.sender_type==='internal_note'?'internal_note':'agent'));let row={id:m.id,message_key:m.message_key||((m.source_type==='ai'?'ai:':'ticket:')+(m.source_id||m.id||0)),source_type:m.source_type||(m.is_initial_concern?'initial_concern':'ticket'),source_id:Number(m.source_id)||0,ticket_sequence:Number(m.ticket_sequence)||0,conversation_sequence:Number(m.conversation_sequence)||0,client_message_id:m.client_message_id||'',is_initial_concern:!!m.is_initial_concern,sender_type:m.sender_type,sender_name:m.sender_name,content:m.content,created_at:m.created_at,attachment_url:m.attachment_url,attachment_name:m.attachment_name,attachment_mime:m.attachment_mime,attachment_kind:m.attachment_kind};if(m.attachment_name)row.content=(row.content?row.content+'\n':'')+'Attachment: '+m.attachment_name;let liveKey=msgKey(row);if(!known.has(liveKey)){known.add(liveKey);$('#messages').insertAdjacentHTML('beforeend',messageHTML(row));}});if(!d.messages?.length)$('#messages').innerHTML='<div class="empty">No messages found.</div>';refreshAgentTranscriptGrouping();let liveMessages=$('#messages');let jumpLive=()=>{liveMessages.scrollTop=liveMessages.scrollHeight};jumpLive();requestAnimationFrame(()=>{jumpLive();requestAnimationFrame(jumpLive)});setTimeout(jumpLive,180);setTimeout(jumpLive,500);$('#messages').querySelectorAll('img').forEach(img=>{if(!img.complete)img.addEventListener('load',()=>$('#messages').scrollTop=$('#messages').scrollHeight,{once:true})});configureLiveConversationFallback();}catch(e){$('#messages').innerHTML='<div class="empty">'+esc(e.message||'Unable to load live conversation')+'</div>';$('#convertLiveToHck').hidden=true;}}
 function showHandoffBanner(data){
  const banner=$('#handoffBanner');if(!banner)return;
  const number=String(data.ticket_number||('HCK-'+(data.ticket_id||'')));
  const source=Number(data.source_id||active||0);
  $('#handoffTitle').textContent='Your follow-up ticket is ready';
  $('#handoffTicketNumber').textContent=number;
  $('#handoffDescription').textContent='Created from HelpCenter conversation #'+source+'. Continue all customer replies in this HCK ticket.';
  const meta=$('#handoffMeta');
  if(meta){
   const row=(icon,label,ok,yes,no)=>'<span><i class="fa-solid '+icon+'" aria-hidden="true"></i><span>'+label+'</span><strong class="'+(ok?'is-accepted':'is-unconfirmed')+'">'+(ok?yes:no)+'</strong></span>';
   meta.innerHTML=row('fa-envelope','Ticket access email',!!data.email_sent,'Accepted','Not confirmed')+row('fa-paper-plane','Follow-up email',!!data.followup_email_sent,'Accepted','Not confirmed')+row('fa-lock','Original conversation',true,'Read-only','Read-only');
  }
  banner.dataset.ticketId=String(Number(data.ticket_id)||0);
  banner.hidden=false;
  const action=$('#handoffContinue');if(action){action.onclick=()=>{const brief=$('#hckHandoffBrief');if(brief)brief.open=false;const composer=$('#composer');if(composer&&!composer.classList.contains('hidden')){composer.scrollIntoView({behavior:'smooth',block:'nearest'});window.setTimeout(()=>$('#replyText')?.focus({preventScroll:true}),250);}else $('#messages')?.scrollIntoView({behavior:'smooth',block:'start'});};}
  const convert=$('#convertLiveToHck');if(convert){convert.hidden=true;convert.disabled=true;convert.innerHTML='<i class="fa-solid fa-ticket" aria-hidden="true"></i><span>Create follow-up ticket</span>';}
  $('#workspace')?.classList.add('hc-followup-created');
  const briefPanel=$('#hckHandoffBrief');
  if(briefPanel){const briefBody=$('#hckHandoffBriefBody');briefPanel.hidden=!(briefBody&&briefBody.textContent.trim());}
  const messages=$('#messages');if(messages){messages.innerHTML='';messages.setAttribute('aria-hidden','true');}
  const composer=$('#composer');if(composer){composer.classList.add('hidden');composer.setAttribute('aria-hidden','true');}
  const closed=$('#closedBanner');if(closed){closed.classList.add('hidden');closed.setAttribute('aria-hidden','true');}
 }
 function confirmLiveFollowup(conversationId){
  return new Promise(resolve=>{
   let overlay=document.getElementById('hcFollowupConfirm');
   if(!overlay){
    overlay=document.createElement('div');overlay.id='hcFollowupConfirm';overlay.className='hc-followup-confirm';overlay.hidden=true;
    overlay.innerHTML='<section class="hc-followup-dialog" role="dialog" aria-modal="true" aria-labelledby="hcFollowupConfirmTitle" aria-describedby="hcFollowupConfirmDescription"><header class="hc-followup-dialog-head"><span class="hc-followup-dialog-icon"><i class="fa-solid fa-ticket"></i></span><div><small class="hc-followup-eyebrow">TICKET HANDOFF</small><h2 id="hcFollowupConfirmTitle">Create a follow-up ticket?</h2><p id="hcFollowupConfirmDescription">Review what will move to HCK before you continue.</p></div><button type="button" class="hc-followup-x" data-followup-cancel aria-label="Close"><i class="fa-solid fa-xmark"></i></button></header><div class="hc-followup-confirm-details"><small>ORIGINAL CONVERSATION</small><strong>HelpCenter conversation #'+Number(conversationId)+'</strong><p>The new HCK ticket will keep the customer&rsquo;s support history together.</p></div><div class="hc-followup-transfer-list"><div><i class="fa-solid fa-comments"></i><span><strong>Conversation history</strong><small>AI and human-agent messages</small></span><i class="fa-solid fa-check"></i></div><div><i class="fa-solid fa-paperclip"></i><span><strong>Available attachments</strong><small>Files associated with the conversation</small></span><i class="fa-solid fa-check"></i></div><div><i class="fa-solid fa-clipboard-list"></i><span><strong>Agent handoff brief</strong><small>Private context for the HCK support team</small></span><i class="fa-solid fa-check"></i></div><div><i class="fa-solid fa-envelope"></i><span><strong>Customer notification</strong><small>Ticket access email is attempted after creation; delivery status is reported</small></span><i class="fa-solid fa-check"></i></div></div><div class="hc-followup-warning"><i class="fa-solid fa-triangle-exclamation"></i><span><strong>This action changes the original conversation to read-only.</strong> All further customer replies must continue in the new HCK ticket.</span></div><div class="hc-followup-dialog-actions"><button type="button" data-followup-cancel>Cancel</button><button type="button" class="is-confirm" data-followup-confirm><i class="fa-solid fa-arrow-right"></i> Create follow-up ticket</button></div></section>';
    document.body.appendChild(overlay);
   }
   let settled=false;const finish=value=>{if(settled)return;settled=true;overlay.hidden=true;document.removeEventListener('keydown',onKey);hcSyncModalLock();resolve(value);};
   const onKey=e=>{if(e.key==='Escape'){e.preventDefault();finish(false);}if(e.key==='Tab'){let buttons=overlay.querySelectorAll('button:not([disabled])'),first=buttons[0],last=buttons[buttons.length-1];if(e.shiftKey&&document.activeElement===first){e.preventDefault();last.focus();}else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus();}}};
   overlay.hidden=false;document.body.classList.add('hc-modal-open');overlay.querySelectorAll('[data-followup-cancel]').forEach(button=>button.onclick=()=>finish(false));overlay.querySelector('[data-followup-confirm]').onclick=()=>finish(true);overlay.onclick=e=>{if(e.target===overlay)finish(false);};document.addEventListener('keydown',onKey);overlay.querySelector('[data-followup-confirm]').focus();
  });
 }
 $('#convertLiveToHck')?.addEventListener('click',async()=>{
  let id=activeLive,btn=$('#convertLiveToHck');if(!id||btn.disabled)return;
  const approved=await confirmLiveFollowup(id);if(!approved)return;
  if(id!==activeLive||btn.disabled)return;
  let createdReceipt=null;
  btn.disabled=true;btn.innerHTML='<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i><span>Creating follow-up…</span>';
  $('#convertLiveStatus').textContent='Transferring the complete conversation…';
  try{
   let r=await post('hc_agent_live_convert',{conversation_id:id});
   if(!r.success)throw new Error(r.data?.message||'Ticket conversion failed.');
   const hckId=Number(r.data.ticket_id||0);
   if(!hckId)throw new Error('The follow-up was created, but the server did not return its ticket ID.');
   createdReceipt={ticket_id:hckId,ticket_number:r.data.ticket_number,source_id:id,email_sent:!!r.data.email_sent,followup_email_sent:!!r.data.followup_email_sent};
   activeHckOriginConverted=true;
   if(liveConversationTimer)clearInterval(liveConversationTimer);liveConversationTimer=null;
   btn.hidden=true;btn.disabled=true;btn.innerHTML='<i class="fa-solid fa-ticket" aria-hidden="true"></i><span>Create follow-up ticket</span>';
   $('#convertLiveStatus').innerHTML='';$('#convertLiveStatus').hidden=true;$('#convertLiveStatus').classList.remove('is-visible');
   const opened=await openHckPreviousTicket(hckId,false);
   activeHckOriginConverted=true;
   showHandoffBanner(createdReceipt);
   if(!opened){$('#handoffDescription').textContent+=' The ticket was created, but its workspace could not be loaded. Open it from your HCK ticket queue.';}
  }catch(e){
   if(createdReceipt){
    activeHckOriginConverted=true;btn.hidden=true;btn.disabled=true;showHandoffBanner(createdReceipt);
    $('#handoffDescription').textContent+=' The ticket exists, but could not be opened automatically. Open '+createdReceipt.ticket_number+' from your HCK ticket queue.';
   }else{
    $('#convertLiveStatus').textContent=e.message||'Conversion failed.';$('#convertLiveStatus').hidden=false;
    btn.disabled=false;btn.hidden=false;btn.innerHTML='<i class="fa-solid fa-ticket"></i><span>Create follow-up ticket</span>';
   }
  }
 });
 let searchMode=false;
 function renderAssignmentAgents(selected){let sel=$('#assignAgent');if(!sel)return;let term=($('#assignAgentSearch')?.value||'').trim().toLowerCase();let filtered=assignmentAgents.filter(a=>!term||String(a.name||'').toLowerCase().includes(term)||String(a.email||'').toLowerCase().includes(term)||String(a.login||'').toLowerCase().includes(term));let selectedAgent=assignmentAgents.find(a=>Number(a.id)===Number(selected));if(selectedAgent&&!filtered.some(a=>Number(a.id)===Number(selected)))filtered.unshift(selectedAgent);let options=[{id:0,label:'Unassigned queue',eligible:true}];filtered.forEach(a=>{let active=Number(a.active)||0,capacity=Math.max(1,Number(a.capacity)||1),isCurrent=Number(a.id)===Number(selected),eligible=isCurrent||(!!a.online&&active<capacity);options.push({id:Number(a.id),label:esc(a.name)+(a.online?' · Available':' · Offline')+' · '+active+'/'+capacity+' HelpCenter conversations'+(isCurrent?' · Current owner':''),eligible:eligible});});sel.innerHTML=options.map(o=>'<option value="'+o.id+'" '+(o.eligible?'':'disabled')+'>'+o.label+'</option>').join('');let wanted=String(selected||0);if(Array.from(sel.options).some(o=>o.value===wanted&&!o.disabled))sel.value=wanted;else if(!Array.from(sel.options).some(o=>o.value===sel.value&&!o.disabled))sel.value='0';let value=$('#hcAssignmentPickerValue'),list=$('#hcAssignmentAgentOptions');if(value){let chosen=Array.from(sel.options).find(o=>o.value===sel.value);value.textContent=chosen?chosen.textContent:'Choose an agent or queue…';}if(list){list.innerHTML=options.map(o=>'<button type="button" class="hc-assignment-agent-option" role="option" data-agent-id="'+o.id+'" aria-selected="'+(String(o.id)===sel.value?'true':'false')+'" '+(o.eligible?'':'disabled')+'><span>'+o.label+'</span><i class="fa-solid fa-check"></i></button>').join('')||'<div class="hc-assignment-empty">No matching agents</div>';}}
 $('#assignAgentSearch')?.addEventListener('input',()=>renderAssignmentAgents($('#assignAgent')?.value||0));
 $('#hcAssignmentPickerToggle')?.addEventListener('click',()=>{let panel=$('#hcAssignmentPickerPanel'),button=$('#hcAssignmentPickerToggle');if(!panel)return;panel.hidden=!panel.hidden;button.setAttribute('aria-expanded',panel.hidden?'false':'true');if(!panel.hidden){$('#assignAgentSearch').value='';renderAssignmentAgents($('#assignAgent')?.value||0);$('#assignAgentSearch').focus();}});
 $('#hcAssignmentAgentOptions')?.addEventListener('click',e=>{let option=e.target.closest('[data-agent-id]');if(!option||option.disabled)return;let select=$('#assignAgent');select.value=String(option.dataset.agentId);renderAssignmentAgents(Number(select.value));$('#hcAssignmentPickerPanel').hidden=true;$('#hcAssignmentPickerToggle').setAttribute('aria-expanded','false');});
 document.addEventListener('click',e=>{let picker=$('#hcAssignmentPicker');if(picker&&!picker.contains(e.target)){let panel=$('#hcAssignmentPickerPanel');if(panel&&!panel.hidden){panel.hidden=true;$('#hcAssignmentPickerToggle').setAttribute('aria-expanded','false');}}});
 $('#tickets').addEventListener('click',e=>{let t=e.target.closest('[data-id]');if(t){if(t.dataset.isHck==='1'&&t.dataset.openUrl){window.location.assign(t.dataset.openUrl);return;}openTicket(t.dataset.id);}});$('#homeTickets')?.addEventListener('click',async e=>{let t=e.target.closest('[data-id]');if(!t)return;if(t.dataset.isHck==='1'&&t.dataset.openUrl){window.location.assign(t.dataset.openUrl);return;}let id=Number(t.dataset.id);active=id;syncSelectedTicketCard(id);homeTab=tab;document.querySelectorAll('.tab').forEach(x=>x.classList.toggle('active',x.dataset.tab===tab));layout.classList.remove('home-mode','inbox-open');layout.classList.add('ticket-mode');$('#homeOverview').style.display='none';await loadList();openTicket(id,false);});$('#back').onclick=()=>{if(activeHck){if(activeHckOriginConverted){goHome();return;}closeHckAgentRealtime();activeHck=0;if(hckPreviousTimer)clearInterval(hckPreviousTimer);hckPreviousTimer=null;if(hckMessagePollTimer)clearInterval(hckMessagePollTimer);hckMessagePollTimer=null;openTicket(active,false);}else goHome();};$('#toggleInbox')?.addEventListener('click',()=>{layout.classList.remove('details-open');layout.classList.toggle('inbox-open');});$('#inboxScrim')?.addEventListener('click',()=>layout.classList.remove('inbox-open'));const detailsPanel=$('#layout'),wideDetails=()=>window.matchMedia('(min-width: 1121px)').matches,openDetails=()=>{if(wideDetails()){detailsPanel.classList.remove('details-collapsed');$('#toggleDetails')?.setAttribute('aria-expanded','true');}else{detailsPanel.classList.add('details-open');$('#toggleDetails')?.setAttribute('aria-expanded','true');}},closeDetails=()=>{if(wideDetails()){detailsPanel.classList.add('details-collapsed');$('#toggleDetails')?.setAttribute('aria-expanded','false');}else{detailsPanel.classList.remove('details-open');$('#toggleDetails')?.setAttribute('aria-expanded','false');}},toggleDetails=()=>{if(wideDetails()){detailsPanel.classList.toggle('details-collapsed');$('#toggleDetails')?.setAttribute('aria-expanded',detailsPanel.classList.contains('details-collapsed')?'false':'true');}else{detailsPanel.classList.toggle('details-open');$('#toggleDetails')?.setAttribute('aria-expanded',detailsPanel.classList.contains('details-open')?'true':'false');}};$('#toggleDetails')?.addEventListener('click',toggleDetails);$('#closeDetails')?.addEventListener('click',closeDetails);$('#detailsScrim')?.addEventListener('click',closeDetails);window.addEventListener('resize',()=>{if(!wideDetails())detailsPanel.classList.remove('details-collapsed');else detailsPanel.classList.remove('details-open');});$('#refreshTickets')?.addEventListener('click',async()=>{let b=$('#refreshTickets');b.disabled=true;b.innerHTML='<i class="fa-solid fa-spinner fa-spin"></i>';try{await loadList();if(active)await openTicket(active,true)}finally{b.disabled=false;b.innerHTML='<i class="fa-solid fa-rotate"></i>'}});let ticketSearchTimer=null,globalSearchRequestId=0,globalSearchPageActive=false,globalSearchReturnState=null,globalSearchHistoryEntry=false;
function saveSearchReturnState(){
 const nodes={layout:layout,home:$('#homeOverview'),workspace:$('#workspace'),blank:$('#blank'),page:$('#hcSearchResultsPage')};
 const attr=(node,name)=>node?node.getAttribute(name):null;
 return {layoutClass:attr(nodes.layout,'class'),homeStyle:attr(nodes.home,'style'),workspaceStyle:attr(nodes.workspace,'style'),workspaceClass:attr(nodes.workspace,'class'),blankStyle:attr(nodes.blank,'style'),blankClass:attr(nodes.blank,'class'),pageHidden:nodes.page?nodes.page.hidden:true,bodyHadSearchClass:document.body.classList.contains('hc-agent-search-open')};
}
function restoreSearchAttribute(node,name,value){if(!node)return;if(value===null)node.removeAttribute(name);else node.setAttribute(name,value);}
function enterGlobalSearchPage(){
 if(!globalSearchPageActive){globalSearchReturnState=saveSearchReturnState();globalSearchPageActive=true;}
 layout.classList.remove('home-mode','ticket-mode','open','inbox-open','details-open','details-collapsed');
 layout.classList.add('hc-search-mode');
 document.body.classList.add('hc-agent-search-open');
 $('#hcSearchResultsPage').hidden=false;
 $('#homeOverview').style.setProperty('display','none','important');
 $('#workspace').style.setProperty('display','none','important');
 $('#workspace').classList.add('hidden');
 $('#blank').style.setProperty('display','none','important');
 $('#blank').classList.add('hidden');
}
function restoreGlobalSearchPage(){
 if(!globalSearchPageActive)return;
 const state=globalSearchReturnState;
 if(state){
  restoreSearchAttribute(layout,'class',state.layoutClass);
  restoreSearchAttribute($('#homeOverview'),'style',state.homeStyle);
  restoreSearchAttribute($('#workspace'),'style',state.workspaceStyle);
  restoreSearchAttribute($('#workspace'),'class',state.workspaceClass);
  restoreSearchAttribute($('#blank'),'style',state.blankStyle);
  restoreSearchAttribute($('#blank'),'class',state.blankClass);
  if(state.bodyHadSearchClass)document.body.classList.add('hc-agent-search-open');else document.body.classList.remove('hc-agent-search-open');
 }else{
  layout.classList.remove('hc-search-mode');
  document.body.classList.remove('hc-agent-search-open');
  $('#hcSearchResultsPage').hidden=true;
 }
 $('#hcSearchResultsPage').hidden=true;
 globalSearchPageActive=false;
 globalSearchReturnState=null;
 globalSearchHistoryEntry=false;
}
function buildSearchUrl(term){const url=agentRouteUrl({view:'search'});url.searchParams.set('hc_search',term);return url;}
function updateSearchUrl(term,fromHistory,wasAlreadyOpen){
 if(fromHistory)return;
 const url=buildSearchUrl(term),state=Object.assign({},history.state||{},{hcSearch:true,hcSearchQuery:term});
 if(!wasAlreadyOpen){history.pushState(state,'',url);globalSearchHistoryEntry=true;}
 else history.replaceState(state,'',url);
}
function renderSearchMessage(icon,title,detail){$('#hcSearchResults').innerHTML='<div class="hc-search-empty"><i class="fa-solid '+icon+'" aria-hidden="true"></i><strong>'+esc(title)+'</strong><span>'+esc(detail)+'</span></div>';}
async function runGlobalSearch(term,options={}){
 const wasAlreadyOpen=globalSearchPageActive;
 const fromHistory=!!options.fromHistory;
 if(fromHistory)globalSearchHistoryEntry=!!(history.state&&history.state.hcSearch);
 term=String(term||'').trim().slice(0,120);
 const searchRequestId=++globalSearchRequestId;
 enterGlobalSearchPage();
 if(!fromHistory)updateSearchUrl(term,false,wasAlreadyOpen);
 const topInput=$('#ticketSearch'),pageInput=$('#hcSearchPageInput');
 if(topInput&&topInput.value!==term)topInput.value=term;
 if(pageInput&&pageInput.value!==term)pageInput.value=term;
 $('#hcSearchCounts').innerHTML='';
 const submit=$('#hcSearchPageSubmit');
 if(term.length<2){if(submit)submit.disabled=false;$('#hcSearchSubtitle').textContent='Enter at least 2 characters to search your support history.';renderSearchMessage('fa-magnifying-glass','Enter at least 2 characters','Search customers, email addresses, ticket IDs, ticket subjects and message content across HelpCenter and HCK.');return;}
 $('#hcSearchSubtitle').textContent='Searching support history for “'+term+'”…';
 if(submit)submit.disabled=true;
 renderSearchMessage('fa-spinner fa-spin','Searching support history…','Matching HelpCenter conversations, HCK tickets and follow-ups.');
 try{
  const r=await post('hc_agent_global_search',{q:term});
  if(searchRequestId!==globalSearchRequestId||!globalSearchPageActive)return;
  if(!r.success)throw new Error(r.data?.message||'Search failed.');
  const rows=Array.isArray(r.data.results)?r.data.results:[],counts=r.data.counts||{};
  $('#hcSearchSubtitle').textContent='Results for “'+term+'”. Select a record to open it.';
  $('#hcSearchCounts').innerHTML='<span><i class="fa-solid fa-comments" aria-hidden="true"></i> '+(Number(counts.conversations)||0)+' conversations</span><span><i class="fa-solid fa-ticket" aria-hidden="true"></i> '+(Number(counts.hck)||0)+' HCK tickets</span><span><i class="fa-solid fa-arrow-right-arrow-left" aria-hidden="true"></i> '+(Number(counts.followups)||0)+' HCK follow-ups</span>';
  $('#hcSearchResults').innerHTML=rows.length?rows.map(x=>{
   const kind=x.kind||'conversation',id=Number(x.id)||0;
   const cls=kind==='followup'?'hc-search-card--followup':kind==='hck'?'hc-search-card--hck':'hc-search-card--conversation';
   const icon=kind==='followup'?'fa-arrow-right-arrow-left':kind==='hck'?'fa-ticket':'fa-comments';
   const label=kind==='followup'?'HCK follow-up':kind==='hck'?'HCK ticket':'HelpCenter conversation';
   const relation=x.relationship?'<small class="hc-search-relationship"><i class="fa-solid fa-link" aria-hidden="true"></i> '+esc(x.relationship)+'</small>':'';
   const body='<span class="hc-search-card-icon"><i class="fa-solid '+icon+'" aria-hidden="true"></i></span><span class="hc-search-card-main"><header><strong>'+esc(x.title||label)+'</strong><em class="hc-search-kind">'+label+'</em></header><p>'+esc(x.preview||x.customer||'No matching message preview')+'</p><small>'+esc(x.number||('#'+id))+' · '+esc(x.customer||'Customer')+' · '+esc(x.email||'')+' · '+esc(x.status||'')+'</small><small><i class="fa-regular fa-clock" aria-hidden="true"></i> '+esc(x.updated_at||'')+'</small>'+relation+'</span>'; 
   if(kind==='conversation')return '<button type="button" class="hc-search-card '+cls+'" data-search-conversation="'+id+'">'+body+'</button>';
   const href=String(x.url||'#');return '<a class="hc-search-card '+cls+'" href="'+esc(href)+'" target="_blank" rel="noopener">'+body+'</a>';
  }).join(''):'<div class="hc-search-empty"><i class="fa-regular fa-folder-open" aria-hidden="true"></i><strong>No matching support records</strong><span>Try another name, email address, ticket number or message phrase.</span></div>';
 }catch(e){
  if(searchRequestId!==globalSearchRequestId||!globalSearchPageActive)return;
  $('#hcSearchSubtitle').textContent='Search could not be completed.';
  renderSearchMessage('fa-triangle-exclamation','Search could not be completed',e.message||'Please try again.');
 }finally{if(submit&&globalSearchPageActive)submit.disabled=false;}
}
function closeGlobalSearch(forTicket=false){
 if(!globalSearchPageActive)return;
 globalSearchRequestId++;
 if(forTicket){
  const url=new URL(window.location.href);url.searchParams.delete('hc_search');
  history.replaceState(Object.assign({},history.state||{},{hcSearch:false}),'',url);
  restoreGlobalSearchPage();
  return;
 }
 if(globalSearchHistoryEntry&&new URL(window.location.href).searchParams.has('hc_search')){history.back();return;}
 const url=new URL(window.location.href);url.searchParams.delete('hc_search');
 history.replaceState(Object.assign({},history.state||{},{hcSearch:false}),'',url);
 restoreGlobalSearchPage();
}
const globalSearchForm=$('#hcGlobalSearchForm');
if(globalSearchForm)globalSearchForm.addEventListener('submit',e=>{e.preventDefault();clearTimeout(ticketSearchTimer);runGlobalSearch($('#ticketSearch').value);});
const pageSearchForm=$('#hcSearchPageForm');
if(pageSearchForm)pageSearchForm.addEventListener('submit',e=>{e.preventDefault();clearTimeout(ticketSearchTimer);runGlobalSearch($('#hcSearchPageInput').value);});
$('#hcSearchBack').addEventListener('click',()=>closeGlobalSearch(false));
$('#hcSearchResults').addEventListener('click',e=>{const b=e.target.closest('[data-search-conversation]');if(!b)return;const id=Number(b.dataset.searchConversation);if(!id)return;closeGlobalSearch(true);searchMode=true;tab='all';openTicket(id,false);});
$('#hcSearchPageInput').addEventListener('input',e=>{clearTimeout(ticketSearchTimer);const value=e.target.value.trim();if(value.length>=2)ticketSearchTimer=setTimeout(()=>runGlobalSearch(value),400);});
$('#ticketSearch').addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();clearTimeout(ticketSearchTimer);runGlobalSearch(e.currentTarget.value);}});
window.addEventListener('popstate',()=>{
 const url=new URL(window.location.href);
 if(url.searchParams.has('hc_search'))runGlobalSearch(url.searchParams.get('hc_search')||'',{fromHistory:true});
 else if(globalSearchPageActive){globalSearchRequestId++;restoreGlobalSearchPage();}
});

 let agentSendInFlight=false,agentPendingCount=0,agentPersistenceQueues=Object.create(null),agentPendingSends=Object.create(null),agentAttachmentSendBusy=false;
 function enqueueAgentPersistence(ticketId,work){
  // Keep permanent transcript inserts in sender order. Realtime publish is
  // started before this queue and the composer remains available.
  let previous=agentPersistenceQueues[ticketId]||Promise.resolve();
  let next=previous.catch(()=>{}).then(work);
  agentPersistenceQueues[ticketId]=next.catch(()=>{});
  return next;
 }
 function agentAttachmentClientMessageId(token){let value=String(token||'');return /^[a-f0-9]{36}$/i.test(value)?'hcfile-'+value.slice(0,24):'';}
 function appendPendingAgentAttachments(entry){
  (entry&&Array.isArray(entry.stagedFiles)?entry.stagedFiles:[]).forEach(file=>{
   let clientId=agentAttachmentClientMessageId(file.token);if(!clientId)return;
   appendUnique([{client_message_id:clientId,sender_type:'agent',sender_name:HCAG.agentName||'You',content:'Sending attachment: '+String(file.name||'Attachment'),created_at:'',_hc_pending:true}],false);
  });
 }
 function markAgentAttachmentsUnconfirmed(entry){
  (entry&&Array.isArray(entry.stagedFiles)?entry.stagedFiles:[]).forEach(file=>{
   let clientId=agentAttachmentClientMessageId(file.token);if(!clientId)return;
   let node=$('#messages').querySelector('[data-client-message-id="'+CSS.escape(clientId)+'"]');
   if(!node||node.dataset.orderPending!=='1')return;
   node.classList.add('hc-message-delivery-uncertain');
   let body=node.querySelector('.hck-admin-msg-body');if(!body)return;
   let status=body.querySelector('.hc-attachment-pending-status');
   if(!status){status=document.createElement('small');status.className='hc-attachment-pending-status';body.appendChild(status);}
   status.textContent='Attachment save not confirmed';
   let retry=body.querySelector('.hc-message-retry');
   if(!retry){retry=document.createElement('button');retry.type='button';retry.className='hc-message-retry';retry.style.cssText='display:block;margin-top:6px;border:0;background:transparent;color:#a33b28;text-decoration:underline;font-family:inherit;font-size:11px;font-weight:600;padding:0;cursor:pointer';retry.addEventListener('click',()=>retryAgentSave(entry.clientId));body.appendChild(retry);}
   retry.textContent='Retry saving';
  });
 }
 function restoreUnconfirmedAgentAttachments(entry){
  let restored=[],alreadyCommitted=0;
  (entry&&Array.isArray(entry.stagedFiles)?entry.stagedFiles:[]).forEach(file=>{
   let clientId=agentAttachmentClientMessageId(file.token);if(!clientId){restored.push(file);return;}
   let node=$('#messages').querySelector('[data-client-message-id="'+CSS.escape(clientId)+'"]');
   let committed=!!(node&&Number(node.dataset.messageId)>0&&node.dataset.orderPending!=='1');
   if(committed){alreadyCommitted++;return;}
   if(node){node.remove();known.delete('client:'+clientId);}
   restored.push(file);
  });
  let staged=new Set(stagedAgentFiles.map(file=>file.token));
  restored.forEach(file=>{if(!staged.has(file.token)){stagedAgentFiles.push(file);staged.add(file.token);}});
  renderAgentStaged();
  requestTicketRefresh();
  return {restored:restored.length,alreadyCommitted:alreadyCommitted};
 }
 function setAgentMessageState(clientId,label,failed,retryLabel){let node=$('#messages').querySelector('[data-client-message-id="'+CSS.escape(String(clientId))+'"]');if(!node)return;let who=node.querySelector('.who');if(who)who.textContent=(HCAG.agentName||'You');let retry=node.querySelector('.hc-message-retry');if(failed){node.classList.add('hc-message-delivery-uncertain');if(!retry){retry=document.createElement('button');retry.type='button';retry.className='hc-message-retry';retry.style.cssText='display:block;margin-top:6px;border:0;background:transparent;color:#a33b28;text-decoration:underline;font-family:inherit;font-size:11px;font-weight:600;padding:0;cursor:pointer';retry.addEventListener('click',()=>retryAgentSave(clientId));node.querySelector('.msg-content')?.appendChild(retry);}retry.textContent=retryLabel||'Retry saving';}else if(retry){retry.remove();node.classList.remove('hc-message-delivery-uncertain');}}
 function finishAgentSaveCount(){agentPendingCount=Math.max(0,agentPendingCount-1);agentSendInFlight=agentPendingCount>0;}
 window.addEventListener('beforeunload',function(e){if(Object.keys(agentPendingSends).length){e.preventDefault();e.returnValue='';}});
 function sendHckAgentMessage(entry){
  if(!entry||entry.saving)return;
  stopHckAgentTyping();
  entry.saving=true;agentPendingCount++;agentSendInFlight=true;
  // Reserve the persistence slot synchronously in submit order. The direct
  // Ably/relay promises have already started independently for every message.
  // Persist immediately; never wait for a socket handshake, publish ACK, or
  // server relay. The PHP save handler emits the durable event after commit.
  // HCK replies persist first; the PHP save handler emits the committed event.
  if(!entry.formData.has('realtime_delivered'))entry.formData.append('realtime_delivered','0');
  let run=enqueueAgentPersistence(entry.ticketId,()=>postFormData(entry.formData,'hck',true,{keepalive:!entry.formData.get('attachments[]')})).then(r=>{
   if(!r||!r.success)throw new Error(r&&r.data&&r.data.message||'HCK reply could not be saved.');
   let node=$('#messages').querySelector('[data-client-message-id="'+CSS.escape(entry.clientId)+'"]');
   if(node){let id=Number(r.data.message_id)||0;if(id){node.dataset.messageKey='hck:'+id;node.dataset.messageId=String(id);}let who=node.querySelector('.who');if(who)who.textContent=(HCAG.agentName||'You');node.classList.remove('hc-message-delivery-uncertain');node.querySelector('.hc-hck-retry')?.remove();}
   delete agentPendingSends[entry.clientId];
   if(Number(activeHck)===Number(entry.ticketId)){
    if(String(entry.formData.get('internal')||'0')==='1')openHckPreviousTicket(entry.ticketId,true);
    else pollHckAgentMessages(entry.clientId);
   }
  }).catch(err=>{
   let node=$('#messages').querySelector('[data-client-message-id="'+CSS.escape(entry.clientId)+'"]');
   if(node){let who=node.querySelector('.who');if(who)who.textContent=(HCAG.agentName||'You');node.classList.add('hc-message-delivery-uncertain');if(!node.querySelector('.hc-hck-retry')){let retry=document.createElement('button');retry.type='button';retry.className='hc-hck-retry';retry.textContent='Retry saving';retry.style.cssText='display:block;margin-top:6px;border:0;background:transparent;color:#a33b28;text-decoration:underline;font-family:inherit;font-size:11px;font-weight:600;padding:0;cursor:pointer';retry.addEventListener('click',()=>sendHckAgentMessage(entry));node.querySelector('.msg-content')?.appendChild(retry);}}
   if(Number(activeHck)===Number(entry.ticketId)){
    if(String(entry.formData.get('internal')||'0')==='1')openHckPreviousTicket(entry.ticketId,true);
    else pollHckAgentMessages(entry.clientId);
   }
   console.warn('[HCK] Agent reply persistence failed; retry is available.',{ticket_id:entry.ticketId,client_message_id:entry.clientId,realtime_delivered:!!entry.realtimeDelivered,error:err});
  }).finally(()=>{entry.saving=false;finishAgentSaveCount();});
  entry.savingPromise=run;return run;
 }
 function saveAgentMessage(entry){
  stopHelpCenterAgentTyping();
  if(entry.savingPromise)return entry.savingPromise;
  entry.saving=true;agentPendingCount++;agentSendInFlight=true;
  let task=enqueueAgentPersistence(entry.ticketId,async()=>{
   let r;
   // Persist first. Realtime is a delivery transport, never a prerequisite
   // for saving a valid agent reply. The authenticated PHP handler publishes
   // the committed row and records failed Ably delivery for retry.
   entry.realtimeDelivered=false;
   if(entry.ids.length){
    let fd=new FormData();fd.append('action','hc_ai_escalation_send_staged');fd.append('nonce',HCAG.nonce);fd.append('ticket_id',entry.ticketId);fd.append('message',entry.text);fd.append('client_message_id',entry.clientId);fd.append('realtime_delivered',entry.realtimeDelivered?'1':'0');entry.ids.forEach(id=>fd.append('staged_ids[]',id));
    r=await postFormData(fd,'agent',true,{keepalive:!entry.ids.length});
   }else{
    r=await post('hc_agent_reply',{ticket_id:entry.ticketId,message:entry.text,client_message_id:entry.clientId,realtime_delivered:entry.realtimeDelivered?1:0});
   }
   if(!r||!r.success)throw new Error(r&&r.data&&r.data.message||'Reply could not be saved.');
   if(r.data.message_data)appendUnique([r.data.message_data],false);
   (r.data.messages||[]).forEach(m=>appendUnique([m],false));
   setAgentMessageState(entry.clientId,'Saved',false);delete agentPendingSends[entry.clientId];
   // Catch up every committed message without trusting the POST response as a cursor.
   requestTicketRefresh();return r;
  }).catch(error=>{
   entry.error=error;setAgentMessageState(entry.clientId,'Save failed · retry',true,'Retry saving');
   if(entry.ids.length&&entry.text){
    markAgentAttachmentsUnconfirmed(entry);
   }else if(!entry.text&&entry.stagedFiles&&entry.stagedFiles.length){
    const recovery=restoreUnconfirmedAgentAttachments(entry);
    delete agentPendingSends[entry.clientId];
    if(recovery.restored&&recovery.alreadyCommitted){
     showAgentSystemToast('info','Unconfirmed attachments restored',recovery.alreadyCommitted+' saved attachment(s) remain in the transcript; only '+recovery.restored+' unconfirmed file(s) were returned to the composer.');
    }else if(recovery.restored){
     showAgentSystemToast('info','Attachments restored to composer','The save was not confirmed. Your files are back in the composer; press Send to retry safely.');
    }else{
     showAgentSystemToast('info','Attachments already saved','The attachment messages are already confirmed in the transcript. Refreshing the conversation.');
    }
   }
   console.error('[HelpCenter] Agent reply could not be saved. The database remains authoritative; retry will reuse the same idempotency key.',{ticket_id:entry.ticketId,client_message_id:entry.clientId,error:error});
   return null;
  }).finally(()=>{entry.saving=false;entry.savingPromise=null;finishAgentSaveCount();});
  entry.savingPromise=task;return task;
 }
 function retryAgentSave(clientId){let entry=agentPendingSends[String(clientId)];if(!entry||entry.saving)return;setAgentMessageState(entry.clientId,'Retrying save…',false);saveAgentMessage(entry);}
 $('#messages').addEventListener('click',e=>{let b=e.target.closest('.hc-message-retry');if(b){e.preventDefault();e.stopPropagation();}});
 $('#send').addEventListener('click',e=>{
  e.preventDefault();
  if(activeHck){
   let text=$('#replyText').value.trim(),files=Array.from($('#file').files||[]);if((!text&&!files.length)||$('#send').disabled||agentUploading)return;
   let ticketId=Number(activeHck),clientId=((window.crypto&&crypto.randomUUID)?crypto.randomUUID():String(Date.now())+'-'+Math.random().toString(16).slice(2));
   let isPrivate=crmComposerMode==='note';
   let fd=new FormData();fd.append('action','hck_admin_reply');fd.append('nonce',HCAG.hckNonce||'');fd.append('ticket_id',ticketId);fd.append('message',text);fd.append('client_message_id',clientId);fd.append('internal',isPrivate?'1':'0');files.forEach(f=>fd.append('attachments[]',f,f.name));
   appendUnique([{client_message_id:clientId,message_key:'client:'+clientId,sender_type:isPrivate?'internal_note':'agent',sender_name:HCAG.agentName||'You',content:text,created_at:'',_hc_pending:true}],false);
   $('#replyText').value='';$('#replyText').style.height='auto';$('#file').value='';$('#stagedAttachments').innerHTML='';$('#stagedAttachments').hidden=true;$('#send').disabled=false;$('#send').innerHTML=isPrivate?'<i class="fa-solid fa-lock"></i> Save private note':'<i class="fa-solid fa-paper-plane"></i> Send reply';
   // HCK replies also persist first. The PHP reply handler publishes the
   // committed row afterward; never expose an optimistic pre-save Ably event.
   let entry={ticketId:ticketId,clientId:clientId,formData:fd,saving:false,savingPromise:null};agentPendingSends[clientId]=entry;sendHckAgentMessage(entry);
   return;
  }
  let text=$('#replyText').value.trim(),ids=stagedAgentFiles.map(x=>x.token),supportTicketId=activeSupportTicketId();if((!text&&!ids.length)||!supportTicketId||$('#send').disabled||agentUploading||agentAttachmentSendBusy)return;
  let ticketId=Number(supportTicketId),clientId=((window.crypto&&crypto.randomUUID)?crypto.randomUUID():String(Date.now())+'-'+Math.random().toString(16).slice(2));
  $('#replyText').value='';$('#replyText').style.height='auto';
  if(text)appendUnique([{client_message_id:clientId,sender_type:'agent',sender_name:HCAG.agentName||'You',content:text,created_at:'',_hc_pending:true}],false);
  // No pre-save Ably publish: the committed PHP save handler emits the event.
  let entry={ticketId:ticketId,clientId:clientId,text:text,ids:ids.slice(),stagedFiles:stagedAgentFiles.slice(),saving:false,savingPromise:null,error:null};agentPendingSends[clientId]=entry;
  if(ids.length){appendPendingAgentAttachments(entry);agentAttachmentSendBusy=true;stagedAgentFiles=[];renderAgentStaged();}
  // Keep the composer ready for the next text while this message is being
  // published/saved. Each message owns its own promise and idempotency key.
  $('#send').removeAttribute('aria-busy');$('#send').disabled=false;$('#send').innerHTML=crmComposerMode==='note'?'<i class="fa-solid fa-lock"></i> Save private note':'<i class="fa-solid fa-paper-plane"></i> Send reply';
  saveAgentMessage(entry).finally(()=>{if(ids.length)agentAttachmentSendBusy=false;});
 });

 $('#replyText').addEventListener('input',function(){this.style.height='auto';this.style.height=Math.min(this.scrollHeight,94)+'px';renderQuickReplySuggestions();if(activeHck)pingHckAgentTyping(!!this.value.trim());else pingHelpCenterAgentTyping(!!this.value.trim());});$('#replyText').addEventListener('keydown',e=>{if(e.key==='Enter'&&!e.shiftKey&&!e.isComposing){e.preventDefault();if(!$('#send').disabled)$('#send').click()}});
 $('#close').onclick=async()=>{let id=activeSupportTicketId();if(!id||$('#close').disabled||!confirm('Close this ticket?'))return;$('#close').disabled=true;try{let r=await post('hc_agent_close',{ticket_id:id});if(r.success){goHome();}else return}catch(e){/* post() reports request/API failures through the system toast host. */}finally{$('#close').disabled=false}};$('#claim').onclick=async()=>{if(activeHck){let b=$('#claim'),ticketId=Number(activeHck);if(b.hidden||b.disabled||b.dataset.canClaim!=='1'||Number(b.dataset.ticketId)!==ticketId)return;b.disabled=true;b.dataset.canClaim='0';try{let r=await post('hc_agent_hck_claim',{ticket_id:ticketId,current_hc_ticket_id:Number(active||activeLive||0)});if(!r.success)throw new Error(r.data?.message||'Could not take ticket.');if(Number(activeHck)===ticketId){closeHckAgentRealtime();await openHckPreviousTicket(ticketId,false);}}catch(e){if(Number(activeHck)===ticketId)await openHckPreviousTicket(ticketId,false);}finally{if(Number(activeHck)===ticketId&&b.isConnected&&Number(b.dataset.ticketId)===ticketId)b.disabled=b.dataset.canClaim!=='1';}return;}let ticketId=activeSupportTicketId(),claimButton=$('#claim');if(!ticketId||claimButton.hidden||claimButton.disabled||claimButton.dataset.canClaim!=='1'||Number(claimButton.dataset.ticketId)!==ticketId)return;claimButton.disabled=true;claimButton.dataset.canClaim='0';try{let r=await post('hc_agent_claim',{ticket_id:ticketId});if(!r.success)throw new Error(r.data?.message||'Could not claim ticket.');if(Number(activeSupportTicketId())===ticketId){if(active)await openTicket(ticketId,false);else if(activeLive)await openLiveTicket(ticketId);}await loadList();}catch(error){if(Number(activeSupportTicketId())===ticketId)await openTicket(ticketId,false);}finally{if(claimButton.isConnected&&Number(claimButton.dataset.ticketId)===ticketId)claimButton.disabled=claimButton.hidden||claimButton.dataset.canClaim!=='1';}};
 document.querySelectorAll('[data-assist]').forEach(button=>button.onclick=async()=>{
  const ticketId=Number(activeSupportTicketId())||0,replyBox=$('#replyText'),draft=String(replyBox?.value||'').trim();
  if(!ticketId){showAgentSystemToast('warning','Open a conversation first','Open an assigned conversation before using AI text assistance.');return;}
  if(!draft){showAgentSystemToast('warning','Draft required','Type a reply before requesting an AI suggestion.');return;}
  button.disabled=true;
  try{
   const response=await post('hc_agent_text_assist',{mode:button.dataset.assist,text:draft,ticket_id:ticketId});
   const resultText=response&&response.data&&response.data.text;
   if(!response||!response.success||typeof resultText!=='string'){
    showAgentSystemToast('error','Text assistance unavailable',response?.data?.message||'The support server returned no usable suggestion.','text-assist-invalid:'+ticketId);
    return;
   }
   // An AI response may arrive after the agent changes ticket or edits the
   // composer. Never write an old response into a different conversation/draft.
   if(Number(activeSupportTicketId())!==ticketId||!replyBox||String(replyBox.value||'').trim()!==draft){
    showAgentSystemToast('info','Text suggestion not applied','The conversation or draft changed while the suggestion was being prepared. Your current draft was left untouched.','text-assist-stale:'+ticketId+':'+draft.slice(0,100));
    return;
   }
   replyBox.value=resultText;
   replyBox.dispatchEvent(new Event('input',{bubbles:true}));
  }catch(error){
   // post() already reports transport and API failures through the Agent Desk toast system.
  }finally{
   if(button.isConnected)button.disabled=false;
  }
 });
 const titleEditModal=$('#hcTitleEditModal'),titleEditForm=$('#hcTitleEditForm'),titleEditInput=$('#hcTitleEditInput'),titleEditError=$('#hcTitleEditError'),titleEditSave=$('#hcTitleEditSave');
 let titleEditReturnFocus=null;
 function closeTitleEditModal(){if(!titleEditModal||titleEditModal.hidden)return;titleEditModal.hidden=true;document.body.classList.remove('hc-title-modal-open');if(titleEditReturnFocus&&titleEditReturnFocus.isConnected)titleEditReturnFocus.focus();}
 function openTitleEditModal(){if(!active||!titleEditModal||!titleEditInput)return;titleEditReturnFocus=$('#editTicketTitle');titleEditInput.value=$('#ticketTitle').textContent.trim();let count=$('#hcTitleEditCount');if(count)count.textContent=String(titleEditInput.value.length)+' / 180';titleEditError.hidden=true;titleEditError.textContent='';titleEditSave.disabled=false;titleEditSave.innerHTML='<i class="fa-solid fa-check" aria-hidden="true"></i> Save title';titleEditModal.hidden=false;document.body.classList.add('hc-title-modal-open');window.setTimeout(()=>{titleEditInput.focus();titleEditInput.select();},30);}
 $('#editTicketTitle')?.addEventListener('click',openTitleEditModal);
 titleEditModal?.querySelectorAll('[data-title-modal-close]').forEach(el=>el.addEventListener('click',closeTitleEditModal));
 titleEditInput?.addEventListener('input',()=>{let count=$('#hcTitleEditCount');if(count)count.textContent=String(titleEditInput.value.length)+' / 180';});
 titleEditModal?.addEventListener('click',e=>{if(e.target===titleEditModal)closeTitleEditModal();});
 document.addEventListener('keydown',e=>{if(!titleEditModal||titleEditModal.hidden)return;if(e.key==='Escape'){e.preventDefault();closeTitleEditModal();}else if(e.key==='Tab'){let focusables=titleEditModal.querySelectorAll('button:not([disabled]),input:not([disabled])'),first=focusables[0],last=focusables[focusables.length-1];if(e.shiftKey&&document.activeElement===first){e.preventDefault();last.focus();}else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus();}}});
 titleEditForm?.addEventListener('submit',async e=>{e.preventDefault();if(!active)return;let next=String(titleEditInput.value||'').trim();if(!next||next.length>180){titleEditError.textContent='Enter a title between 1 and 180 characters.';titleEditError.hidden=false;titleEditInput.focus();return;}let ticketId=Number(active);titleEditSave.disabled=true;titleEditInput.disabled=true;titleEditSave.innerHTML='<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> Saving…';titleEditError.hidden=true;try{let r=await post('hc_agent_title_update',{ticket_id:ticketId,title:next});if(!r.success)throw new Error(r.data?.message||'Title could not be saved.');if(Number(active)===ticketId){$('#ticketTitle').textContent=r.data.title;let row=tickets.find(x=>Number(x.id)===ticketId);if(row)row.title=r.data.title;loadList(undefined,{silent:true});}closeTitleEditModal();}catch(err){titleEditError.textContent=err.message||'Title could not be saved. Please try again.';titleEditError.hidden=false;}finally{titleEditSave.disabled=false;titleEditInput.disabled=false;titleEditSave.innerHTML='<i class="fa-solid fa-check" aria-hidden="true"></i> Save title';}});
 $('#generateSummary')?.addEventListener('click',async()=>{let ticketId=activeSupportTicketId(),b=$('#generateSummary'),box=$('#summarySide');if(!activeHck&&!ticketId)return;b.disabled=true;b.setAttribute('aria-busy','true');b.innerHTML='<i class="fa-solid fa-circle-notch fa-spin" aria-hidden="true"></i> Generating…';box.classList.add('hc-summary-generating');box.setAttribute('aria-live','polite');box.textContent='';try{let r=activeHck?await postHck('hck_generate_ticket_ai_summary',{ticket_id:activeHck}):await post('hc_agent_summary',{ticket_id:ticketId});if(!r.success)throw new Error(r.data?.message||'Summary generation failed');box.classList.remove('hc-summary-generating');box.innerHTML='<article class="hc-ai-summary-card"><div class="hc-ai-summary-card-head"><i class="fa-solid fa-wand-magic-sparkles"></i> Final conversation summary</div><div class="hc-ai-summary-content">'+renderMarkdown(r.data.summary||'No summary returned.')+'</div></article>';b.innerHTML='<i class="fa-solid fa-rotate"></i> Regenerate summary';}catch(e){box.classList.remove('hc-summary-generating');box.textContent=e.message||'Could not generate summary.';b.innerHTML='<i class="fa-solid fa-rotate"></i> Try again';}finally{b.disabled=false;b.removeAttribute('aria-busy');}});
  $('#assignTicket')?.addEventListener('click',async()=>{let ticketId=activeSupportTicketId();if(!ticketId)return;let target=Number($('#assignAgent').value||0);if(!confirm('Reassign ticket #'+ticketId+' to '+($('#assignAgent').selectedOptions[0]?.textContent||'the unassigned queue')+'?'))return;let b=$('#assignTicket');b.disabled=true;try{let r=await post('hc_agent_transfer',{ticket_id:ticketId,agent_id:target});if(!r.success)throw new Error(r.data?.message||'Reassignment failed');goHome();}catch(e){/* post() reports reassignment request failures through the Agent Desk toast host. */}finally{b.disabled=false;}});
  var stagedAgentFiles=[],agentUploading=false,agentUploadXhr=null,agentUploadSequence=0,cancelAgentUpload=null;
  function clearStagedAgentFiles(){
   agentUploadSequence++;
   if(agentUploadXhr){try{agentUploadXhr.abort();}catch(e){}agentUploadXhr=null;}
   agentUploading=false;
   (stagedAgentFiles||[]).forEach(f=>post('hc_ai_escalation_cancel_staged',{ticket_id:activeSupportTicketId(),staged_id:f.token}).catch(()=>{}));
   stagedAgentFiles=[];$('#file').value='';$('#stagedAttachments').innerHTML='';$('#stagedAttachments').hidden=true;$('#uploadProgress').hidden=true;
   if(cancelAgentUpload)cancelAgentUpload.hidden=true;
   $('#attach').disabled=false;
  }
  function renderAgentStaged(){
   let box=$('#stagedAttachments');box.innerHTML='';
   stagedAgentFiles.forEach(f=>{let chip=document.createElement('span');chip.className='staged-agent-file';let name=document.createElement('span');name.textContent=f.name+' · '+(f.size/1048576).toFixed(2)+' MB';let remove=document.createElement('button');remove.type='button';remove.textContent='×';remove.setAttribute('aria-label','Remove '+f.name);remove.onclick=()=>{let index=stagedAgentFiles.indexOf(f);stagedAgentFiles=stagedAgentFiles.filter(x=>x.token!==f.token);renderAgentStaged();Promise.resolve(post('hc_ai_escalation_cancel_staged',{ticket_id:activeSupportTicketId(),staged_id:f.token})).then(r=>{if(!r||!r.success)throw new Error(r&&r.data&&r.data.message||'File removal could not be confirmed.');}).catch(error=>{if(!stagedAgentFiles.some(x=>x.token===f.token)){stagedAgentFiles.splice(Math.min(index,stagedAgentFiles.length),0,f);renderAgentStaged();}/* post() already reports the removal failure through the toast host. */});};chip.append(name,remove);box.appendChild(chip);});
   box.hidden=!stagedAgentFiles.length;
  }
  $('#attach').onclick=()=>$('#file').click();
  $('#file').onchange=()=>{
   let files=Array.from($('#file').files||[]);if(!files.length)return;
   if(activeHck){if(files.length>Number(HCAG.maxFiles||3)){showAgentSystemToast('warning','Attachment limit reached','You can attach up to '+HCAG.maxFiles+' files to one message.');$('#file').value='';return;}let box=$('#stagedAttachments');box.innerHTML=files.map(f=>'<span class="staged-agent-file">'+esc(f.name)+' · '+(f.size/1048576).toFixed(2)+' MB</span>').join('');box.hidden=false;return;}
   const ticketId=activeSupportTicketId();
   if(!ticketId){showAgentSystemToast('warning','No conversation selected','Open an assigned conversation before attaching a file.');$('#file').value='';return;}
   if(stagedAgentFiles.length+files.length>Number(HCAG.maxFiles||3)){showAgentSystemToast('warning','Attachment limit reached','You can attach up to '+HCAG.maxFiles+' files to one message.');$('#file').value='';return;}
   const run=++agentUploadSequence;agentUploading=true;$('#attach').disabled=true;cancelAgentUpload.hidden=false;
   let index=0;
   const uploadIds=files.map(()=>((window.crypto&&crypto.randomUUID)?crypto.randomUUID():String(Date.now())+'-'+Math.random().toString(16).slice(2)));
   const finishError=(message)=>{if(run!==agentUploadSequence)return;agentUploading=false;agentUploadXhr=null;$('#attach').disabled=false;$('#file').value='';$('#uploadProgress').hidden=true;cancelAgentUpload.hidden=true;renderAgentStaged();showAgentSystemToast('error','Attachment upload failed',message);};
   const uploadOne=(file,nonceRetried,uploadId,attempt)=>{
    if(run!==agentUploadSequence||!agentUploading)return;
    const fd=new FormData();fd.append('action','hc_ai_escalation_stage_upload');fd.append('nonce',HCAG.nonce);fd.append('ticket_id',ticketId);fd.append('client_upload_id',uploadId);fd.append('file',file);
    const xhr=new XMLHttpRequest();agentUploadXhr=xhr;xhr.open('POST',HCAG.ajax,true);xhr.withCredentials=true;xhr.timeout=120000;
    $('#uploadProgress').hidden=false;$('#uploadProgressBar').style.width='0%';$('#uploadProgressText').textContent='Uploading '+file.name+'…';
    xhr.upload.onprogress=e=>{if(e.lengthComputable&&run===agentUploadSequence){let pct=Math.round(e.loaded/e.total*100);$('#uploadProgressBar').style.width=pct+'%';$('#uploadProgressText').textContent='Uploading '+file.name+' · '+pct+'%';}};
    const retrySameUpload=(label)=>{if(attempt<8&&run===agentUploadSequence&&agentUploading){$('#uploadProgressText').textContent=label||'Checking the previous upload…';window.setTimeout(()=>{if(run===agentUploadSequence&&agentUploading)uploadOne(file,nonceRetried,uploadId,attempt+1);},Math.min(5000,900*(attempt+1)));return true;}return false;};
    xhr.onload=async()=>{
     if(run!==agentUploadSequence)return;
     let r;try{r=JSON.parse(xhr.responseText)}catch(e){r=null;}
     if(xhr.status>=200&&xhr.status<300&&r&&r.success){if(!stagedAgentFiles.some(x=>x.token===r.data.token))stagedAgentFiles.push({token:r.data.token,name:r.data.name||file.name,size:r.data.size||file.size});renderAgentStaged();next();return;}
     if(!nonceRetried&&isNonceFailure(r,xhr.responseText)){
      try{await refreshPortalNonces();if(run!==agentUploadSequence||!agentUploading)return;uploadOne(file,true,uploadId,attempt);}
      catch(error){finishError(error.message||'Your agent session expired. Sign in again and retry the attachment.');}
      return;
     }
     if((xhr.status===409||xhr.status===0)&&retrySameUpload('Checking whether '+file.name+' was already uploaded…'))return;
     finishError(r&&r.data&&r.data.message||('Upload failed (HTTP '+xhr.status+'). If this is a large file, check Nginx client_max_body_size and PHP upload_max_filesize/post_max_size.'));
    };
    xhr.onerror=()=>{if(!retrySameUpload('Network interrupted. Checking the previous upload…'))finishError('Network error during upload.');};
    xhr.ontimeout=()=>{if(!retrySameUpload('Upload response timed out. Checking the previous upload…'))finishError('Upload timed out. Try a smaller file or check the server upload limits.');};
    xhr.onabort=()=>{if(run===agentUploadSequence)finishError('Upload cancelled.');};
    xhr.send(fd);
   };
   function next(){
    if(run!==agentUploadSequence||!agentUploading)return;
    if(index>=files.length){agentUploading=false;agentUploadXhr=null;$('#attach').disabled=false;$('#file').value='';$('#uploadProgress').hidden=true;cancelAgentUpload.hidden=true;renderAgentStaged();return;}
    const file=files[index],uploadId=uploadIds[index];index++;uploadOne(file,false,uploadId,0);
   }
   next();
  };
  cancelAgentUpload=document.createElement('button');cancelAgentUpload.type='button';cancelAgentUpload.className='upload-cancel';cancelAgentUpload.textContent='Cancel upload';
  cancelAgentUpload.onclick=()=>{agentUploadSequence++;const xhr=agentUploadXhr;agentUploadXhr=null;agentUploading=false;if(xhr){try{xhr.abort();}catch(e){}}$('#attach').disabled=false;$('#file').value='';$('#uploadProgress').hidden=true;cancelAgentUpload.hidden=true;};
  $('#uploadProgress').appendChild(cancelAgentUpload);
 const preview=$('#attachmentPreview'),previewContent=$('#previewContent'),previewDownload=$('#previewDownload');let previewUrl='';function closePreview(){preview.hidden=true;previewContent.innerHTML='';previewUrl='';document.body.classList.remove('hc-preview-open');}document.querySelectorAll('[data-preview-close]').forEach(x=>x.addEventListener('click',closePreview));document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!preview.hidden)closePreview()});document.addEventListener('click',e=>{let b=e.target.closest('[data-preview-url]');if(!b)return;let url=b.dataset.previewUrl,name=b.dataset.previewName||'Attachment',kind=b.dataset.previewKind,mime=b.dataset.previewMime||'';previewUrl=url;$('#previewTitle').textContent=name;previewContent.innerHTML='';if(kind==='image'||mime.startsWith('image/')){let img=document.createElement('img');img.src=url;img.alt=name;previewContent.appendChild(img);}else if(kind==='video'||mime.startsWith('video/')){let video=document.createElement('video');video.src=url;video.controls=true;video.autoplay=false;video.playsInline=true;previewContent.appendChild(video);}else{let a=document.createElement('a');a.href=url;a.className='preview-download';a.target='_blank';a.rel='noopener';a.textContent='Open attachment';previewContent.appendChild(a);}previewDownload.href=url+(url.indexOf('?')>=0?'&':'?')+'download=1';previewDownload.setAttribute('download',name);preview.hidden=false;document.body.classList.add('hc-preview-open');});
 let heartbeatFailures=0,lastHeartbeatOk=0,connectionSince=0,connectionState='is-checking';const connectionNode=$('#footerNetwork');function paintConnection(state){if(!connectionNode)return;connectionState=state;if(state!=='is-good')connectionSince=0;connectionNode.classList.remove('is-checking','is-good','is-unstable','is-offline');connectionNode.classList.add(state);let label=state==='is-good'?'Internet connected':state==='is-unstable'?'Connection unstable':'Internet disconnected';connectionNode.querySelector('b').textContent=label;let warning=$('#connectionWarning');if(warning){warning.hidden=state==='is-good'||state==='is-checking';warning.textContent=state==='is-offline'?'Internet connection lost. Live updates and new assignments may stop until you reconnect.':'Your internet connection is unstable. Live updates may be delayed; HelpCenter is retrying automatically.';}}let hcAvailableSince=0,hcAvailableAccumulated=0;function updateConnectionUptime(){let clock=$('#footerClock'),session=$('#footerSession');let now=new Date();if(clock)clock.textContent=new Intl.DateTimeFormat('en-GB',{timeZone:'UTC',day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit',second:'2-digit',hour12:true}).format(now)+' GMT';if(session){let sec=hcAvailableAccumulated+(available&&hcAvailableSince?Math.floor((Date.now()-hcAvailableSince)/1000):0),h=String(Math.floor(sec/3600)).padStart(2,'0'),m=String(Math.floor(sec%3600/60)).padStart(2,'0'),ss=String(sec%60).padStart(2,'0');session.textContent=available?'Available '+h+':'+m+':'+ss:'Available time paused';}}async function heartbeat(){if(!navigator.onLine){heartbeatFailures=Math.max(heartbeatFailures,2);paintConnection('is-offline');return;}try{let r=await post('hc_agent_presence');if(r.success){heartbeatFailures=0;lastHeartbeatOk=Date.now();if(!connectionSince)connectionSince=Date.now();paintConnection('is-good');let wasAvailable=available;available=!!r.data.available;hcAvailableAccumulated=Math.max(0,Number(r.data.available_seconds_today)||0);hcAvailableSince=available?Date.now():0;renderAvailability();if(available!==wasAvailable)configureRealtimeFallback(hcRealtimeConnected);}else{heartbeatFailures++;paintConnection(heartbeatFailures>=3?'is-offline':'is-unstable');}}catch(e){heartbeatFailures++;paintConnection(heartbeatFailures>=3?'is-offline':'is-unstable');}}window.addEventListener('online',()=>{heartbeatFailures=0;paintConnection('is-unstable');heartbeat();});document.addEventListener('visibilitychange',()=>{if(!document.hidden){heartbeat();configureRealtimeFallback(hcRealtimeConnected);}else{if(ticketTimer)clearInterval(ticketTimer);ticketTimer=null;if(listTimer)clearInterval(listTimer);listTimer=null;if(hckPreviousTimer)clearInterval(hckPreviousTimer);hckPreviousTimer=null;if(liveConversationTimer)clearInterval(liveConversationTimer);liveConversationTimer=null;}});window.addEventListener('offline',()=>{heartbeatFailures=3;paintConnection('is-offline');});setInterval(updateConnectionUptime,1000);setInterval(updateRelativeTimes,30000);updateConnectionUptime();document.addEventListener('click',unlockAgentAlerts,{once:true});$('#availability').onclick=async()=>{let next=!available;let b=$('#availability');b.disabled=true;try{let r=await post('hc_agent_presence',{available:next?1:0,manual_toggle:1});if(r.success){available=!!r.data.available;hcAvailableAccumulated=Math.max(0,Number(r.data.available_seconds_today)||0);hcAvailableSince=available?Date.now():0;renderAvailability();configureRealtimeFallback(hcRealtimeConnected);}else return;}catch(e){/* post() reports availability request failures through the Agent Desk toast host. */}finally{b.disabled=false}};
 function syncAgentViewport(){let h=window.visualViewport?window.visualViewport.height:window.innerHeight;document.documentElement.style.setProperty('--hc-agent-vh',Math.max(320,Math.round(h))+'px');}syncAgentViewport();if(window.visualViewport){window.visualViewport.addEventListener('resize',syncAgentViewport);window.visualViewport.addEventListener('scroll',syncAgentViewport);}window.addEventListener('resize',syncAgentViewport);$('#replyText').addEventListener('focus',()=>{syncAgentViewport();setTimeout(()=>{let c=$('#composer');if(c)c.scrollIntoView({block:'end',behavior:'smooth'});},80)});
 $('#replyText').addEventListener('blur',()=>{if(activeHck)stopHckAgentTyping();else stopHelpCenterAgentTyping();});
 document.addEventListener('visibilitychange',()=>{if(document.hidden){stopHelpCenterAgentTyping();stopHckAgentTyping();}});
 renderAvailability();ensureAgentAlertSettings();document.addEventListener('click',unlockAgentAlerts,{once:true});let initialUrl=new URL(window.location.href),initialSearch=initialUrl.searchParams.get('hc_search'),pathTicket=(location.pathname.match(/\/support-agent\/ticket\/(\d+)\/?/)||[])[1],pathQueue=(location.pathname.match(/\/support-agent\/queue\/(assigned|closed|created)\/?/)||[])[1],initialTicket=Number(HCAG.route?.ticket||pathTicket||initialUrl.searchParams.get('ticket')||0),initialTab=HCAG.route?.tab||pathQueue||initialUrl.searchParams.get('tab')||'assigned',initialView=HCAG.route?.view||'';if(['closed','created'].includes(initialTab)){tab=initialTab;homeTab=initialTab;document.querySelectorAll('.tab').forEach(x=>x.classList.toggle('active',x.dataset.tab===initialTab));}if(initialSearch!==null||initialView==='search'){runGlobalSearch(initialSearch||'',{fromHistory:true});}else if(initialTicket&&/^\d+$/.test(String(initialTicket))){searchMode=true;openTicket(initialTicket,false);}else{loadList();}if(initialView==='profile')openAgentProfile();heartbeat();setInterval(heartbeat,10000);configureRealtimeFallback(false);

/* v131 Kapture-style CRM workflows. Private collaboration data is kept outside the customer transcript. */ 
function hcSyncModalLock(){const open=!!document.querySelector('.hc-crm-modal:not([hidden]),.hc-preview-modal:not([hidden]),.hc-followup-confirm:not([hidden])');document.body.classList.toggle('hc-modal-open',open);}
// Keep fixed overlays outside the transformed/scrolled ticket workspace. A fixed
// descendant of the workspace can otherwise behave like an ordinary page section.
document.querySelectorAll('.hc-crm-modal,.hc-preview-modal').forEach(modal=>{if(modal.parentElement!==document.body)document.body.appendChild(modal);});
function crmModal(id,open){const node=document.getElementById(id);if(!node)return;if(node.parentElement!==document.body)document.body.appendChild(node);node.hidden=!open;hcSyncModalLock();if(open){window.requestAnimationFrame(()=>{const first=node.querySelector('input:not([disabled]),textarea:not([disabled]),select:not([disabled]),button:not([disabled])');if(first)first.focus();});}}
function crmContextTab(name){
 const aliases={additional:'details',side:'notes',past:'previous',activity:'history'};
 const target=aliases[name]||name;
 if(typeof setContextView==='function'){setContextView(['customer','details','additional'].includes(target)?'profile':target);return;}
 const section=$('#details [data-context-section="'+target+'"]');if(section){section.open=true;}
}
document.querySelectorAll('[data-crm-close]').forEach(b=>b.addEventListener('click',()=>{let m=b.closest('.hc-crm-modal');if(m){m.hidden=true;hcSyncModalLock();}}));
document.addEventListener('keydown',e=>{if(e.key==='Escape'){document.querySelectorAll('.hc-crm-modal:not([hidden])').forEach(m=>m.hidden=true);hcSyncModalLock();}});
function closeHckAgentRealtime(){
 stopHckAgentTyping();setHckCustomerTypingIndicator(false,activeHck);if(hckPrivateNoteSyncTimer){clearTimeout(hckPrivateNoteSyncTimer);hckPrivateNoteSyncTimer=null;}
 hckRealtimeGeneration++;hckRealtimeTicketId=0;hckRealtimePending=0;hckRealtimeConnected=false;hckRealtimeConnectPromise=null;
 if(hckRealtimeConnection){try{hckRealtimeConnection.close();}catch(e){}hckRealtimeConnection=null;}
 configureHckPreviousFallback();
}
function hckAgentMessageRow(message){
  const m=message||{},atts=Array.isArray(m.attachments)?m.attachments:[],first=atts[0]||{};
  const attachments=atts.map(a=>({url:String(a.url||''),name:String(a.name||a.filename||'Attachment'),mime:String(a.mime||a.mime_type||''),kind:String(a.kind||'')}));
  return {id:Number(m.id)||0,client_message_id:String(m.client_message_id||''),message_key:m.client_message_id?'client:'+String(m.client_message_id):'hck:'+(Number(m.id)||0),sender_type:'visitor',sender_name:m.sender_name||'Customer',content:String(m.content||''),created_at:m.created_at||'Just now',attachment_name:first.name||first.filename||'',attachment_url:first.url||'',attachment_mime:first.mime||first.mime_type||'',attachment_kind:first.kind||(String(first.mime||first.mime_type||'').startsWith('image/')?'image':(String(first.mime||first.mime_type||'').startsWith('video/')?'video':'file')),attachments:attachments};
 }
function hckAgentReceive(event,eventName,channelName,ticketId,generation){
 if(generation!==hckRealtimeGeneration||Number(activeHck)!==Number(ticketId))return;
 if(eventName==='hck.typing'&&channelName==='hck-customer-'+ticketId){setHckCustomerTypingIndicator(!!(event&&event.typing),ticketId);return;}
 if(eventName==='hck.note.updated'&&channelName==='hck-staff-'+ticketId){if(hckPrivateNoteSyncTimer)clearTimeout(hckPrivateNoteSyncTimer);hckPrivateNoteSyncTimer=setTimeout(()=>{hckPrivateNoteSyncTimer=null;if(Number(activeHck)===Number(ticketId))openHckPreviousTicket(ticketId,true);},160);return;}
 if(eventName!=='hck.message'||channelName!=='hck-customer-'+ticketId)return;
 const m=event&&event.message;if(!m||m.is_internal||m.sender_type==='agent')return;
 setHckCustomerTypingIndicator(false,ticketId);
 const row=hckAgentMessageRow(m),added=appendUnique([row],false);hckAfterId=Math.max(hckAfterId,Number(row.id)||0);
 if(added){notifyAgent('New customer message','HCK ticket #'+ticketId+' · '+String(row.content||'New message received').replace(/\s+/g,' ').slice(0,115),ticketId,msgKey(row));}
}
function connectHckAgentRealtime(ticketId){
 ticketId=Number(ticketId)||0;if(!ticketId||!window.HCRealtimeClient||!window.Ably)return Promise.resolve(null);
 if(hckRealtimeTicketId===ticketId&&(hckRealtimeConnection||hckRealtimeConnectPromise))return hckRealtimeConnectPromise||Promise.resolve(hckRealtimeConnection);
 closeHckAgentRealtime();const generation=++hckRealtimeGeneration;hckRealtimeTicketId=ticketId;hckRealtimePending=ticketId;hckRealtimeConnected=false;configureHckPreviousFallback();
 hckRealtimeConnectPromise=window.HCRealtimeClient.connect({ajaxUrl:HCAG.ajax,nonce:HCAG.hckNonce,channelType:'hck_ticket',ticketId:ticketId,sourceHcTicketId:Number(active||activeLive||0)},(ev,eventName,channelName)=>hckAgentReceive(ev,eventName,channelName,ticketId,generation),state=>{
  if(generation!==hckRealtimeGeneration)return;hckRealtimeConnected=state==='connected';configureHckPreviousFallback();
  console.debug('[HCK Ably] Agent Desk ticket '+ticketId+': '+state);
  if(hckRealtimeConnected)pollHckAgentMessages();
 }).then(connection=>{
  if(generation!==hckRealtimeGeneration||Number(activeHck)!==ticketId){connection.close();return null;}
  hckRealtimeConnection=connection;hckRealtimePending=0;hckRealtimeConnected=true;configureHckPreviousFallback();console.info('[HCK Ably] Agent Desk subscribed to HCK ticket '+ticketId);pollHckAgentMessages();return connection;
 }).catch(error=>{
  if(generation!==hckRealtimeGeneration)return null;hckRealtimePending=0;hckRealtimeTicketId=0;hckRealtimeConnected=false;hckRealtimeConnectPromise=null;console.warn('[HCK Ably] Agent Desk ticket connection failed; incremental polling enabled.',{ticket_id:ticketId,error:error});configureHckPreviousFallback();return null;
 });
 return hckRealtimeConnectPromise;
}
async function pollHckAgentMessages(clientMessageId=''){
 const ticketId=Number(activeHck)||0;clientMessageId=String(clientMessageId||'');
 if(!ticketId||document.hidden)return;
 if(hckMessagePollBusy){if(clientMessageId)hckMessagePollQueuedClientIds.add(clientMessageId);else hckMessagePollQueued=true;return;}
 hckMessagePollBusy=true;try{
  const request={ticket_id:ticketId,after_id:hckAfterId,source_hc_ticket_id:Number(active||activeLive||0)};
  if(clientMessageId)request.client_message_id=clientMessageId;
  const r=await postHck('hck_poll_new_messages',request);
  if(!r.success)throw new Error(r.data?.message||'HCK message recovery failed.');
  if(Number(activeHck)!==ticketId)return;
  (r.data.messages||[]).forEach(m=>{
   if(m.is_internal)return;
   if(m.sender_type!=='agent')setHckCustomerTypingIndicator(false,ticketId);
   const sender=m.sender_type==='agent'?'agent':'visitor',atts=Array.isArray(m.attachments)?m.attachments:[],first=atts[0]||{};
   const attachments=atts.map(a=>({url:String(a.url||''),name:String(a.name||a.filename||'Attachment'),mime:String(a.mime||a.mime_type||''),kind:String(a.kind||'')}));
   const row={id:Number(m.id)||0,client_message_id:String(m.client_message_id||''),message_key:m.client_message_id?'client:'+m.client_message_id:'hck:'+m.id,sender_type:sender,sender_name:m.sender_name||(sender==='agent'?'Support agent':'Customer'),content:String(m.content||''),created_at:m.created_at||'',attachment_name:first.name||first.filename||'',attachment_url:first.url||'',attachment_mime:first.mime||first.mime_type||'',attachment_kind:first.kind||(String(first.mime||first.mime_type||'').startsWith('image/')?'image':(String(first.mime||first.mime_type||'').startsWith('video/')?'video':'file')),attachments:attachments};
   const added=appendUnique([row],false);
   if(added&&sender==='visitor')notifyAgent('New customer message','HCK ticket #'+ticketId+' · '+String(row.content||'New message received').replace(/\s+/g,' ').slice(0,115),ticketId,msgKey(row));
   hckAfterId=Math.max(hckAfterId,Number(m.id)||0);
  });
  hckAfterId=Math.max(hckAfterId,Number(r.data.last_id)||0);
 }catch(e){console.warn('[HCK] Incremental message recovery failed:',e.message||e);}finally{
  hckMessagePollBusy=false;
  const queuedClientIds=Array.from(hckMessagePollQueuedClientIds);hckMessagePollQueuedClientIds.clear();
  const queuedGeneral=hckMessagePollQueued;hckMessagePollQueued=false;
  if(Number(activeHck)>0&&!document.hidden){
   queuedClientIds.forEach(id=>window.setTimeout(()=>pollHckAgentMessages(id),0));
   if(queuedGeneral)window.setTimeout(()=>pollHckAgentMessages(),0);
  }
 }
}
function configureHckPreviousFallback(){
 if(hckPreviousTimer)clearInterval(hckPreviousTimer);hckPreviousTimer=null;
 if(activeHck&&!document.hidden){hckPreviousTimer=setInterval(()=>{if(activeHck&&!document.hidden&&!hckRealtimeConnected)pollHckAgentMessages();},1500);}
 if(hckMessagePollTimer)clearInterval(hckMessagePollTimer);hckMessagePollTimer=null;
 if(activeHck&&!document.hidden&&hckRealtimeConnected){hckMessagePollTimer=setInterval(()=>{if(activeHck&&!document.hidden)pollHckAgentMessages();},20000);}
}
function agentCanTakeHckTicket(data){
 const ticket=data&&data.ticket&&typeof data.ticket==='object'?data.ticket:{};
 const status=String(ticket.status||'').toLowerCase();
 const assigned=['assigned_agent_id','agent_id','assigned_to'].some(field=>Number(ticket[field]||0)>0);
 const name=String(ticket.agent_name||'').trim();
 const hasNamedAssignee=!!name&&!/^(unassigned|none|—|-)$/.test(name.toLowerCase());
 return !!data&&!!data.can_claim&&!data.can_handle&&!assigned&&!hasNamedAssignee&&['open','in_progress','awaiting_reply'].includes(status);
}
async function openHckPreviousTicket(ticketId,incremental=false){
 if(!incremental)stopHckAgentTyping();
 const requestedTicketId=Number(ticketId)||0;if(!requestedTicketId)return false;
 const currentHcId=Number(active||activeLive||0);if(!currentHcId)return false;
 const requestGeneration=++hckPreviousRequestSeq;
 if(!incremental){
  const receipt=$('#handoffBanner');if(receipt)receipt.hidden=true;
  $('#hcLiveSupportInfoCard').hidden=true;
  clearStagedAgentFiles();
  if(Number(activeHck)!==Number(ticketId)){hckAfterId=0;closeHckAgentRealtime();}
  activeHck=requestedTicketId;
  syncAgentQueueReadOnly();
  $('#claim').hidden=true;$('#claim').disabled=true;$('#claim').dataset.canClaim='0';$('#claim').dataset.ticketId=String(requestedTicketId);
  // The shared composer may belong to the previous HelpCenter/HCK ticket.
  // Fail closed until this HCK ticket's server-side can_handle permission is known.
  $('#composer').classList.add('hidden');
  $('#replyText').disabled=true;
  $('#send').disabled=true;
  $('#attach').disabled=true;
  setComposerMode('reply');
  connectHckAgentRealtime(activeHck);
  if(hckPreviousTimer)clearInterval(hckPreviousTimer);
  hckPreviousTimer=null;
  if(liveConversationTimer)clearInterval(liveConversationTimer);liveConversationTimer=null;
  if(ticketTimer)clearInterval(ticketTimer);
  layout.classList.remove('inbox-open');
  layout.classList.add('open','ticket-mode');
  $('#homeOverview').style.display='none';
  
  $('#handoffBanner').hidden=true;
  $('#ticketTitle').textContent='Loading HCK ticket…';
  $('#ticketMeta').textContent='Previous customer ticket';
  $('#messages').innerHTML=conversationLoadingMarkup('Loading follow-up ticket','Restoring the original conversation and current ticket replies…');
  ['prioritySelect','ticketStatusSelect'].forEach(id=>$('#'+id).dataset.dirty='');
 }
 if(Number(activeHck)!==requestedTicketId)return false;

 const box=$('#messages');
 const oldScroll=box.scrollTop;
 const wasBottom=(box.scrollHeight-box.scrollTop-box.clientHeight)<70;
 try{
  let r=await post('hc_agent_hck_ticket',{ticket_id:requestedTicketId,current_hc_ticket_id:currentHcId});
  if(requestGeneration!==hckPreviousRequestSeq||Number(activeHck)!==requestedTicketId)return false;
  if(!r.success)throw new Error(r.data?.message||'Could not open previous ticket.');
  let d=r.data,t=d.ticket;
  hckAfterId=Math.max(hckAfterId,...(Array.isArray(d.messages)?d.messages.map(m=>Number(m.id)||0):[0]));
  $('#ticketTitle').textContent=(t.number||('#'+t.id))+' · '+(t.subject||'Support ticket');
  $('#ticketMeta').textContent=(t.status||'').replace(/_/g,' ')+' · '+(t.agent_name||'Unassigned')+' · Updated '+(t.updated_at||'');
  $('#detailId').textContent=t.number||('#'+t.id);
  $('#detailName').textContent=t.customer_name||'—';
  $('#detailEmail').textContent=t.customer_email||'—';
  $('#detailPhone').textContent=t.customer_phone||'Not available';
  $('#detailAssignedTo').textContent=t.agent_name||'Unassigned';
  $('#detailAssignedToAdditional').textContent=t.agent_name||'Unassigned';
  $('#contextCustomerName').textContent=t.customer_name||'Customer';
  $('#contextCustomerEmail').textContent=t.customer_email||'No email on file';
  $('#contextAvatar').textContent=(t.customer_name||'C').trim().charAt(0).toUpperCase();
  $('#detailIssue').textContent=t.subject||'No issue description provided.';
  $('#detailPriority').textContent=t.priority||'—';
  $('#detailStatus').textContent=t.status||'—';
  if(!incremental||!$('#prioritySelect').dataset.dirty)$('#prioritySelect').value=t.priority||'normal';
  if(!incremental||!$('#ticketStatusSelect').dataset.dirty){
   $('#ticketStatusSelect').innerHTML='<option value="open">Open</option><option value="in_progress">In progress</option><option value="awaiting_reply">Awaiting reply</option><option value="resolved">Resolved</option><option value="closed">Closed</option>';
   $('#ticketStatusSelect').value=t.status||'open';
  }
  const queueReadOnly=isAgentQueueReadOnly('hck');
  const canHandle=!!d.can_handle&&!queueReadOnly;
  $('#replyText').disabled=!canHandle;
  $('#send').disabled=!canHandle;
  ['prioritySelect','ticketStatusSelect','saveTicketMeta'].forEach(id=>{let el=$('#'+id);if(el)el.disabled=!canHandle;});
  ['subStatusSelect','ticketTagsInput','assignTicket','assignAgent','assignAgentSearch','editCustomer','editCustomerInline','composeEmail','openInternalNoteModal','newSideConversation'].forEach(id=>{let el=$('#'+id);if(el)el.disabled=true;});
  const canTakeTicket=agentCanTakeHckTicket(d)&&!queueReadOnly;
  $('#claim').dataset.ticketId=String(requestedTicketId);
  $('#claim').dataset.canClaim=canTakeTicket?'1':'0';
  $('#claim').hidden=!canTakeTicket;
  $('#claim').disabled=!canTakeTicket;
  $('#claim').innerHTML='<i class="fa-solid fa-hand" aria-hidden="true"></i> Take ticket';
  $('#claim').title=canTakeTicket?'Take this unassigned ticket':'Only unassigned HCK tickets can be taken';
  $('#close').hidden=true;
  $('#composer').classList.toggle('hidden',!canHandle);
  $('#attach').disabled=!canHandle;
  $('#generateSummary').disabled=!canHandle;
  syncAgentQueueReadOnly();
  $('#convertLiveToHck').hidden=true;
  $('#sideConversationList').innerHTML='<div class="hc-private-empty">Side conversations are attached to the active HelpCenter conversation. Use Internal Note for this HCK ticket.</div>';
  $('#summarySide').innerHTML=t.ai_summary?'<article class="hc-ai-summary-card"><div class="hc-ai-summary-card-head"><i class="fa-solid fa-wand-magic-sparkles"></i> Final ticket summary</div><div class="hc-ai-summary-content">'+renderMarkdown(t.ai_summary)+'</div></article>':'No AI summary has been generated for this HCK ticket yet.';
  const briefText=String(d.handoff_brief||'');const briefPanel=$('#hckHandoffBrief'),briefBody=$('#hckHandoffBriefBody');if(briefPanel&&briefBody){briefBody.innerHTML=briefText?renderHandoffBrief(briefText):'';briefPanel.hidden=!briefText;}
  $('#privateNotesList').innerHTML='';
  let privateRows=(d.messages||[]).filter(m=>m.is_internal&&!['HelpCenter Handoff Brief','AI Ticket Summary'].includes(String(m.sender_name||'')));activeHckPrivateNotes=privateRows;
  $('#privateNoteCount').textContent=String(privateRows.length);
  if(privateRows.length){privateRows.forEach(m=>{let el=document.createElement('article');el.className='hc-private-note'+(m.is_deleted?' is-deleted':'');el.dataset.hckNoteId=String(m.id);if(m.is_deleted){el.innerHTML=`<div class="hc-note-audit"><i class="fa-solid fa-trash"></i> Private note deleted by ${esc(m.deleted_by_name||'agent')} · ${esc(m.deleted_at||m.created_at||'')}</div>`;}else{let h=document.createElement('header');h.innerHTML=`<span><i class="fa-solid fa-lock"></i> ${esc(m.sender_name||'Agent')}</span><time>${esc(m.created_at||'')}</time>`;let p=document.createElement('p');p.textContent=m.message||'';el.append(h,p);if(m.edited_at){let audit=document.createElement('div');audit.className='hc-note-audit';audit.innerHTML=`<i class="fa-solid fa-pen"></i> Edited by ${esc(m.edited_by_name||'agent')} · ${esc(m.edited_at)}`;el.append(audit);}if(m.can_edit){let actions=document.createElement('div');actions.className='hc-note-actions';actions.innerHTML=`<button type="button" data-hck-note-edit="${Number(m.id)}"><i class="fa-solid fa-pen"></i> Edit</button><button type="button" data-hck-note-delete="${Number(m.id)}"><i class="fa-solid fa-trash"></i> Delete</button>`;el.append(actions);}}$('#privateNotesList').appendChild(el);});}
  else $('#privateNotesList').innerHTML='<div class="hc-private-empty">No internal notes on this ticket.</div>';
  $('#ticketActivity').innerHTML=(d.activity||[]).length?d.activity.map(a=>'<div class="hc-activity-item"><strong>'+esc(a.title||'Ticket update')+'</strong><small>'+esc(a.actor||'System')+' · '+esc(a.created_at||'')+'</small><p>'+esc(a.detail||'')+'</p></div>').join(''):'<div class="hc-private-empty">No ticket activity recorded.</div>';
  if(!incremental){$('#detailAttachments').innerHTML='';box.innerHTML='';}
  const existingKeys=new Set(Array.from(box.querySelectorAll('[data-message-key]')).map(node=>node.getAttribute('data-message-key')));
  (d.messages||[]).forEach(m=>{
   if(m.is_internal&&m.sender_name==='HelpCenter Handoff Brief')return;
   let who=m.is_internal?'internal_note':(m.sender_type==='ai'?'ai':(m.sender_type==='visitor'||m.sender_type==='customer'?'visitor':m.sender_type==='system'?'system':m.is_admin?'agent':'visitor'));
   let firstFile=(m.attachments||[])[0]||{};
   let mime=firstFile.mime||'';
   let kind=mime.startsWith('image/')?'image':(mime.startsWith('video/')?'video':'file');
   let messageKey='hck:'+m.id,clientId=String(m.client_message_id||'');
   const historyAttachments=(m.attachments||[]).map(a=>({url:String(a.url||''),name:String(a.filename||a.name||'Attachment'),mime:String(a.mime||a.mime_type||''),kind:String(a.kind||'')}));
   let row={id:m.id,message_key:messageKey,client_message_id:clientId,sender_type:who,sender_name:m.sender_name||m.sender_type,sender_user_id:Number(m.user_id)||0,is_internal_note:!!m.is_internal,is_edited:!!m.edited_at,edited_by_name:m.edited_by_name||'',is_deleted:!!m.is_deleted,deleted_at:m.deleted_at||'',deleted_by_name:m.deleted_by_name||'',can_edit_note:!!m.can_edit_note||!!m.can_edit,content:m.message||'',created_at:m.created_at,attachment_name:firstFile.filename||'',attachment_url:firstFile.url||'',attachment_mime:mime,attachment_kind:kind,attachments:historyAttachments};
   if(m.attachments?.length){
    m.attachments.forEach((a,index)=>{
     let attachmentKey='hck:'+m.id+':'+index;
     let already=Array.from($('#detailAttachments').querySelectorAll('[data-hck-attachment-key]')).some(el=>el.dataset.hckAttachmentKey===attachmentKey);
     if(!already){let el=document.createElement('a');el.className='hc-history-card';el.dataset.hckAttachmentKey=attachmentKey;el.href=a.url||'#';el.target='_blank';el.rel='noopener';el.download=a.filename||'Attachment';el.textContent=a.filename||'Attachment';$('#detailAttachments').appendChild(el);}
    });
   }
   let existingClient=clientId?box.querySelector('[data-client-message-id="'+CSS.escape(clientId)+'"]'):null;
   if(existingClient){
    let wrap=document.createElement('div');wrap.innerHTML=messageHTML(row);let replacement=wrap.firstElementChild;
    if(replacement)existingClient.replaceWith(replacement);
    existingKeys.add(messageKey);
    return;
   }
   if(existingKeys.has(messageKey))return;
   existingKeys.add(messageKey);
   box.insertAdjacentHTML('beforeend',messageHTML(row));
  });
  if(!$('#detailAttachments').children.length)$('#detailAttachments').innerHTML='<span class="muted">No attachments</span>';
  refreshAgentTranscriptGrouping();
  if(!box.querySelector('[data-message-key]')&&!d.messages?.length)box.innerHTML='<div class="empty">No messages found.</div>';
  paintAgentSla(d.sla);
  if(incremental&&!wasBottom)box.scrollTop=oldScroll;else if(incremental&&box.scrollHeight>oldScroll)box.scrollTop=box.scrollHeight;else box.scrollTop=box.scrollHeight;
  if(!incremental)configureHckPreviousFallback();
  return true;
 }catch(e){if(requestGeneration!==hckPreviousRequestSeq||Number(activeHck)!==requestedTicketId)return false;if(incremental)return false;$('#claim').hidden=true;$('#claim').disabled=true;$('#claim').dataset.canClaim='0';$('#replyText').disabled=true;$('#send').disabled=true;$('#attach').disabled=true;$('#composer').classList.add('hidden');box.innerHTML='<div class="empty">'+esc(e.message||'Could not open previous ticket.')+'</div>';return false;}
}
$('#customerHistory')?.addEventListener('click',e=>{let b=e.target.closest('[data-hck-ticket]');if(b)openHckPreviousTicket(Number(b.dataset.hckTicket));});
function renderPrivateNotes(){const box=$('#privateNotesList');if(!box)return;$('#privateNoteCount').textContent=String(crmPrivateNotes.length);if(!crmPrivateNotes.length){box.innerHTML='<div class="hc-private-empty">No private notes yet. Add investigation details or handover context for other agents.</div>';return;}box.innerHTML=crmPrivateNotes.map(n=>{if(Number(n.is_deleted))return `<article class="hc-private-note is-deleted"><div class="hc-note-audit"><i class="fa-solid fa-trash"></i> Note deleted by ${esc(n.deleted_by_name||'support agent')} · ${esc(n.deleted_at||'')}</div></article>`;let actions=n.can_edit?`<div class="hc-note-actions"><button type="button" data-note-edit="${Number(n.id)}"><i class="fa-solid fa-pen"></i> Edit</button><button type="button" data-note-delete="${Number(n.id)}"><i class="fa-solid fa-trash"></i> Delete</button></div>`:'';let audit=n.updated_at?`<div class="hc-note-audit"><i class="fa-solid fa-pen"></i> Edited by ${esc(n.updated_by_name||'support agent')} · ${esc(n.updated_at)}</div>`:'';return `<article class="hc-private-note" data-note-id="${Number(n.id)}"><header><span><i class="fa-solid fa-lock"></i> ${esc(n.author_name||'Support agent')}</span><time>${esc(n.created_at||'')}</time></header><p>${esc(n.note||'')}</p>${audit}${actions}</article>`}).join('');}
function renderSideRows(){const box=$('#sideConversationList');const count=$('#sideConversationCount');if(count)count.textContent=String(crmSideRows.length);if(!box)return;if(!crmSideRows.length){box.innerHTML='<div class="hc-private-empty">No private side conversations for this ticket yet. Start one to bring another agent into the investigation.</div>';return;}box.innerHTML=crmSideRows.map(x=>`<button type="button" class="hc-side-item" data-side-id="${Number(x.id)}"><strong>${esc(x.subject||'Side conversation')}</strong><small>With ${esc(Number(x.created_by)===Number(HCAG.currentUserId)?(x.recipient_name||'agent'):(x.created_by_name||'agent'))} · ${esc(x.updated_at||x.created_at||'')}</small></button>`).join('');}
function renderTicketActivity(rows){const box=$('#ticketActivity');if(!box)return;let a=(rows||[]).slice(-60).reverse();if(!a.length){box.innerHTML='<div class="hc-private-empty">No activity has been recorded yet.</div>';return;}box.innerHTML=a.map(m=>{let label=m.sender_type==='visitor'?'Customer':m.sender_type==='ai'?'AI assistant':m.sender_type==='system'?'System':'Support agent';let content=String(m.content||'').replace(/\s+/g,' ').slice(0,220);return `<div class="hc-activity-item"><strong>${esc(label)} · ${esc(m.sender_name||'')}</strong><small>${esc(m.created_at||'')}</small><p>${esc(content)}</p></div>`}).join('');}
function activeSupportTicketId(){return Number(active||activeLive||0)||0;}
async function loadWorkspaceExtras(ticketId, messages, ticket){if(!ticketId)return;try{let r=await post('hc_agent_workspace_data',{ticket_id:ticketId});if(!r.success)throw new Error(r.data?.message||'Workspace details unavailable');if(activeSupportTicketId()!==Number(ticketId))return;crmCurrentTicket=ticket||crmCurrentTicket;crmPrivateNotes=r.data.notes||[];crmSideRows=r.data.side_conversations||[];renderPrivateNotes();renderSideRows();let meta=r.data.meta||{};if($('#subStatusSelect'))$('#subStatusSelect').value=meta.sub_status||'';if($('#ticketTagsInput'))$('#ticketTagsInput').value=(meta.tags||[]).join(', ');renderTicketActivity(messages||[]);}catch(e){console.warn('Could not load private CRM workspace details:',e);if($('#privateNotesList'))$('#privateNotesList').innerHTML='<div class="hc-private-empty">Private workspace details could not be loaded. Refresh the ticket to retry.</div>';}}
function setComposerMode(mode){crmComposerMode=mode==='note'?'note':'reply';document.querySelectorAll('[data-compose-mode]').forEach(b=>b.classList.toggle('active',b.dataset.composeMode===crmComposerMode));$('#replyText').placeholder=crmComposerMode==='note'?'Write a private internal note for support agents…':'Write a professional reply to the customer…';$('#send').innerHTML=crmComposerMode==='note'?'<i class="fa-solid fa-lock"></i> Save private note':'<i class="fa-solid fa-paper-plane"></i> Send reply';$('#send').classList.toggle('hc-private-send',crmComposerMode==='note');if($('#attach'))$('#attach').disabled=crmComposerMode==='note'||isAgentQueueReadOnly(activeHck?'hck':'helpcenter');}
document.querySelectorAll('#composer [data-compose-mode]').forEach(button=>button.addEventListener('click',event=>{event.preventDefault();if(!button.disabled)setComposerMode(button.dataset.composeMode);}));
$('#messages')?.addEventListener('click',async e=>{let edit=e.target.closest('[data-hck-note-edit]'),del=e.target.closest('[data-hck-note-delete]');if(!edit&&!del)return;let id=Number((edit||del).dataset[edit?'hckNoteEdit':'hckNoteDelete']),row=activeHckPrivateNotes.find(n=>Number(n.id)===id);if(!row)return;if(edit){let value=window.prompt('Edit this private HCK note:',row.message||'');if(value===null)return;try{let r=await postHck('hck_edit_internal_note',{ticket_id:activeHck,message_id:id,message:value});if(!r.success)throw new Error(r.data?.message||'Could not edit note.');await openHckPreviousTicket(activeHck,false);}catch(err){/* post()/postHck() already reports request failures through Agent Desk toasts. */}}else if(window.confirm('Delete this private HCK note? Its text will be removed and an audit marker will remain.')){try{let r=await postHck('hck_delete_internal_note',{ticket_id:activeHck,message_id:id});if(!r.success)throw new Error(r.data?.message||'Could not delete note.');await openHckPreviousTicket(activeHck,false);}catch(err){/* post()/postHck() already reports request failures through Agent Desk toasts. */}}});
$('#privateNotesList')?.addEventListener('click',async e=>{let edit=e.target.closest('[data-note-edit]'),del=e.target.closest('[data-note-delete]'),hckEdit=e.target.closest('[data-hck-note-edit]'),hckDel=e.target.closest('[data-hck-note-delete]');if(edit||del){let id=Number((edit||del).dataset[edit?'noteEdit':'noteDelete']),row=crmPrivateNotes.find(n=>Number(n.id)===id);if(!row)return;if(edit){let value=window.prompt('Edit this private note:',row.note||'');if(value===null)return;try{let r=await post('hc_agent_workspace_note_edit',{ticket_id:activeSupportTicketId(),note_id:id,note:value});if(!r.success)throw new Error(r.data?.message||'Could not edit note.');if(!ticketRealtimeConnected)requestTicketRefresh(true);await loadWorkspaceExtras(activeSupportTicketId(),[],crmCurrentTicket);}catch(err){/* post()/postHck() already reports request failures through Agent Desk toasts. */}}else if(window.confirm('Delete this private note? Its text will be removed and an audit entry will remain.')){try{let r=await post('hc_agent_workspace_note_delete',{ticket_id:activeSupportTicketId(),note_id:id});if(!r.success)throw new Error(r.data?.message||'Could not delete note.');if(!ticketRealtimeConnected)requestTicketRefresh(true);await loadWorkspaceExtras(activeSupportTicketId(),[],crmCurrentTicket);}catch(err){/* post()/postHck() already reports request failures through Agent Desk toasts. */}}return;}if(hckEdit||hckDel){let id=Number((hckEdit||hckDel).dataset[hckEdit?'hckNoteEdit':'hckNoteDelete']),row=activeHckPrivateNotes.find(n=>Number(n.id)===id);if(!row)return;if(hckEdit){let value=window.prompt('Edit this private HCK note:',row.message||'');if(value===null)return;try{let r=await postHck('hck_edit_internal_note',{ticket_id:activeHck,message_id:id,message:value});if(!r.success)throw new Error(r.data?.message||'Could not edit note.');await openHckPreviousTicket(activeHck,false);}catch(err){/* post()/postHck() already reports request failures through Agent Desk toasts. */}}else if(window.confirm('Delete this private HCK note? Its text will be removed and an audit marker will remain.')){try{let r=await postHck('hck_delete_internal_note',{ticket_id:activeHck,message_id:id});if(!r.success)throw new Error(r.data?.message||'Could not delete note.');await openHckPreviousTicket(activeHck,false);}catch(err){/* post()/postHck() already reports request failures through Agent Desk toasts. */}}}});
async function submitPrivateNote(text){const ticketId=activeSupportTicketId();if(!ticketId||!text.trim())throw new Error('Open an assigned conversation before saving a private note.');let r=await post('hc_agent_workspace_note',{ticket_id:ticketId,note:text.trim()});if(!r.success)throw new Error(r.data?.message||'Private note could not be saved.');if(r.data?.message_data)appendUnique([r.data.message_data],false);await loadWorkspaceExtras(ticketId,[],crmCurrentTicket);crmContextTab('notes');}
let privateNoteInFlight=false;$('#send').addEventListener('click',async e=>{if(crmComposerMode!=='note'||activeHck)return;e.preventDefault();e.stopImmediatePropagation();let text=$('#replyText').value.trim(),ticketId=activeSupportTicketId();if(!text||!ticketId||$('#send').disabled||privateNoteInFlight)return;privateNoteInFlight=true;let btn=$('#send');btn.disabled=true;try{await submitPrivateNote(text);$('#replyText').value='';$('#replyText').style.height='auto';}catch(err){/* submitPrivateNote() reports request failures through post() toasts. */}finally{privateNoteInFlight=false;btn.disabled=false;setComposerMode('reply');}},true);
$('#openInternalNoteModal')?.addEventListener('click',()=>{if(!activeHck&&!activeSupportTicketId()){showAgentSystemToast('warning','Open a conversation first','Select an assigned HelpCenter or HCK conversation before adding an internal note.');return;}$('#hcInternalNoteText').value='';crmModal('hcInternalNoteModal',true);});
$('#saveInternalNote')?.addEventListener('click',async()=>{let text=$('#hcInternalNoteText').value.trim(),b=$('#saveInternalNote');if((!activeHck&&!activeSupportTicketId())||!text){showAgentSystemToast('warning','Note not ready','Open a ticket and enter a note before saving.');return;}b.disabled=true;try{if(activeHck){let r=await postHck('hck_admin_reply',{ticket_id:activeHck,message:text,internal:1});if(!r.success)throw new Error(r.data?.message||'Could not save HCK private note.');await openHckPreviousTicket(activeHck,false);}else{await submitPrivateNote(text);}$('#hcInternalNoteText').value='';crmModal('hcInternalNoteModal',false);}catch(e){/* post()/postHck() already reports request failures through Agent Desk toasts. */}finally{b.disabled=false;}});
$('#privateNotesList')?.addEventListener('click',()=>{});
const hcEmailTemplates={acknowledgement:'Thank you for contacting us. We are following up on your support request and reviewing the details. We will share an update as soon as we have confirmed information.',progress:'We wanted to share a quick update on your support request. Our team is continuing to review the details. We will contact you again when we have a confirmed update.',details:'To help us investigate this further, could you please share the following details?\n\n[Add the specific information you need from the customer.]',checkin:'We are following up to check whether the solution shared for your support request has resolved the issue. Please let us know if you need any further assistance.'};
const emailMessage=$('#hcEmailMessage'),emailCount=$('#hcEmailMessageCount'),emailSend=$('#sendCustomerEmail');
function updateEmailComposer(){if(emailCount)emailCount.textContent=(emailMessage?.value.length||0).toLocaleString()+' / 5,000';if(emailSend)emailSend.disabled=!$('#hcEmailSubject')?.value.trim()||!emailMessage?.value.trim();}
document.querySelectorAll('[data-email-template]').forEach(button=>button.addEventListener('click',()=>{if(!emailMessage)return;emailMessage.value=hcEmailTemplates[button.dataset.emailTemplate]||'';updateEmailComposer();emailMessage.focus();emailMessage.setSelectionRange(emailMessage.value.length,emailMessage.value.length);document.querySelectorAll('[data-email-template]').forEach(x=>x.classList.toggle('active',x===button));}));
emailMessage?.addEventListener('input',updateEmailComposer);$('#hcEmailSubject')?.addEventListener('input',updateEmailComposer);
$('#composeEmail')?.addEventListener('click',()=>{const ticketId=activeSupportTicketId();if(!ticketId){showAgentSystemToast('warning','No conversation selected','Open an assigned conversation before emailing the customer.');return;}const email=$('#detailEmail').textContent||'No email';$('#hcEmailRecipient').textContent=email;$('#hcEmailTicketContext').textContent='HelpCenter conversation #'+ticketId+' · '+($('#detailName').textContent||'Customer');$('#hcEmailSubject').value='Update regarding your support request #'+ticketId;emailMessage.value='';document.querySelectorAll('[data-email-template]').forEach(x=>x.classList.remove('active'));updateEmailComposer();crmModal('hcEmailModal',true);});
emailSend?.addEventListener('click',async()=>{let ticketId=activeSupportTicketId(),subject=$('#hcEmailSubject').value.trim(),message=emailMessage.value.trim(),b=emailSend;if(!ticketId||!subject||!message){showAgentSystemToast('warning','Email details required','Choose an assigned conversation and enter both a subject and message.');return;}if(b.disabled)return;b.disabled=true;b.innerHTML='<i class="fa-solid fa-spinner fa-spin"></i><span>Sending email…</span>';try{let r=await post('hc_agent_send_followup_email',{ticket_id:ticketId,subject,message});if(!r.success)throw new Error(r.data?.message||'Email could not be sent.');crmModal('hcEmailModal',false);showAgentSystemToast('success','Follow-up email sent',r.data?.message||'The customer follow-up email was sent.');}catch(e){/* post() reports request failures through the Agent Desk toast host. */}finally{b.disabled=false;b.innerHTML='<i class="fa-regular fa-paper-plane"></i><span>Send follow-up email</span>';updateEmailComposer();}});
function openSideComposer(){const ticketId=activeSupportTicketId();if(!ticketId){showAgentSystemToast('warning','No conversation selected','Open an assigned conversation before starting a side conversation.');return;}let select=$('#hcSideRecipient');let agents=(assignmentAgents||[]).filter(a=>Number(a.id)!==Number(HCAG.currentUserId));select.innerHTML=agents.map(a=>`<option value="${Number(a.id)}">${esc(a.name)}${a.online?' · Available':' · Offline'}</option>`).join('');if(!agents.length){showAgentSystemToast('warning','No other agents available','There are no other HelpCenter agents in the directory to invite.');return;}$('#hcSideSubject').value='Ticket #'+ticketId+' · Internal help';$('#hcSideMessage').value='';crmModal('hcSideConversationModal',true);}
$('#newSideConversation')?.addEventListener('click',openSideComposer);
$('#createSideConversation')?.addEventListener('click',async()=>{let ticketId=activeSupportTicketId(),b=$('#createSideConversation'),recipient_id=Number($('#hcSideRecipient').value||0),subject=$('#hcSideSubject').value.trim(),message=$('#hcSideMessage').value.trim();if(!ticketId||!recipient_id||!subject||!message){showAgentSystemToast('warning','Side conversation details required','Choose an agent and enter a subject and message.');return;}b.disabled=true;b.textContent='Creating…';try{let r=await post('hc_agent_workspace_side_create',{ticket_id:ticketId,recipient_id,subject,message});if(!r.success)throw new Error(r.data?.message||'Side conversation could not be created.');crmModal('hcSideConversationModal',false);if(!ticketRealtimeConnected)requestTicketRefresh(true);await loadWorkspaceExtras(activeSupportTicketId(),[],crmCurrentTicket);crmContextTab('side');openSideThread(r.data.id);}catch(e){/* post() reports request failures through the Agent Desk toast host. */}finally{b.disabled=false;b.textContent='Start conversation';}});
async function openSideThread(sideId){let r=await post('hc_agent_workspace_side_get',{side_id:sideId});if(!r.success)throw new Error(r.data?.message||'Could not load side conversation.');crmContextTab('side');crmCurrentSide=Number(sideId);$('#hcSideThreadTitle').textContent=r.data.side.subject||'Side conversation';let box=$('#hcSideThreadMessages');box.innerHTML=(r.data.messages||[]).map(m=>`<article class="hc-side-message"><strong>${esc(m.author_name||'Agent')}</strong><time>${esc(m.created_at||'')}</time><p>${esc(m.content||'')}</p></article>`).join('')||'<div class="hc-private-empty">No messages yet.</div>';box.scrollTop=box.scrollHeight;crmModal('hcSideThreadModal',true);}
$('#sideConversationList')?.addEventListener('click',e=>{let b=e.target.closest('[data-side-id]');if(!b)return;openSideThread(Number(b.dataset.sideId)).catch(()=>{/* post() reports request failures through the Agent Desk toast host. */});});
$('#sendSideThreadReply')?.addEventListener('click',async()=>{let message=$('#hcSideThreadReply').value.trim(),b=$('#sendSideThreadReply');if(!crmCurrentSide||!message)return;b.disabled=true;try{let r=await post('hc_agent_workspace_side_reply',{side_id:crmCurrentSide,message});if(!r.success)throw new Error(r.data?.message||'Private reply failed.');$('#hcSideThreadReply').value='';await openSideThread(crmCurrentSide);if(!ticketRealtimeConnected)requestTicketRefresh(true);await loadWorkspaceExtras(activeSupportTicketId(),[],crmCurrentTicket);}catch(e){/* post() reports request failures through the Agent Desk toast host. */}finally{b.disabled=false;}});
function openCustomerEdit(){if(!activeSupportTicketId())return;$('#hcCustomerName').value=$('#detailName').textContent==='—'?'':$('#detailName').textContent;$('#hcCustomerEmail').value=$('#detailEmail').textContent==='—'?'':$('#detailEmail').textContent;crmModal('hcCustomerModal',true);}
$('#editCustomer')?.addEventListener('click',openCustomerEdit);$('#editCustomerInline')?.addEventListener('click',openCustomerEdit);
$('#saveCustomerDetails')?.addEventListener('click',async()=>{let ticketId=activeSupportTicketId(),b=$('#saveCustomerDetails'),name=$('#hcCustomerName').value.trim(),email=$('#hcCustomerEmail').value.trim();if(!ticketId||!name||!email){showAgentSystemToast('warning','Customer details required','Enter a customer name and a valid email address.');return;}b.disabled=true;try{let r=await post('hc_agent_workspace_update',{ticket_id:ticketId,customer_name:name,customer_email:email});if(!r.success)throw new Error(r.data?.message||'Customer details were not updated.');$('#detailName').textContent=name;$('#detailEmail').textContent=email;$('#contextCustomerName').textContent=name;$('#contextCustomerEmail').textContent=email;$('#contextAvatar').textContent=name.charAt(0).toUpperCase();crmModal('hcCustomerModal',false);await loadList();if(active)await openTicket(active,true);else if(activeLive)await refreshLiveConversation(activeLive);}catch(e){/* post() reports request failures through the Agent Desk toast host. */}finally{b.disabled=false;}});
['prioritySelect','ticketStatusSelect','subStatusSelect','ticketTagsInput'].forEach(id=>{let el=$('#'+id);if(el){el.addEventListener(id==='ticketTagsInput'?'input':'change',()=>{el.dataset.dirty='1';});}});
  $('#saveTicketMeta')?.addEventListener('click',async()=>{let b=$('#saveTicketMeta');if(activeHck){b.disabled=true;try{let pr=await postHck('hck_admin_change_priority',{ticket_id:activeHck,priority:$('#prioritySelect').value});if(!pr.success)throw new Error(pr.data?.message||'Priority update failed.');let st=await postHck('hck_admin_change_status',{ticket_id:activeHck,status:$('#ticketStatusSelect').value});if(!st.success)throw new Error(st.data?.message||'Status update failed.');['prioritySelect','ticketStatusSelect'].forEach(id=>$('#'+id).dataset.dirty='');await openHckPreviousTicket(activeHck,true);}catch(e){/* postHck() reports request failures through the Agent Desk toast host. */}finally{b.disabled=false;}return;}let ticketId=activeSupportTicketId(),tags=$('#ticketTagsInput').value.split(',').map(x=>x.trim()).filter(Boolean),priority=$('#prioritySelect').value,sub_status=$('#subStatusSelect').value;if(!ticketId)return;b.disabled=true;b.textContent='Saving…';try{let r=await post('hc_agent_workspace_update',{ticket_id:ticketId,priority,ticket_status:$('#ticketStatusSelect').value,sub_status,tags:JSON.stringify(tags)});if(!r.success)throw new Error(r.data?.message||'Ticket details could not be saved.');$('#detailPriority').innerHTML='<span class="priority">'+esc(priority)+'</span>';$('#detailStatus').textContent=r.data.ticket_status||$('#ticketStatusSelect').value;showAgentSystemToast('success','Ticket details saved','The conversation priority, status and tags were updated.');loadList();}catch(e){/* post() reports request failures through the Agent Desk toast host. */}finally{b.disabled=false;b.innerHTML='<i class="fa-solid fa-floppy-disk"></i> Save ticket details';}});
$('#quickReplySelect')?.addEventListener('change',e=>{let v=e.target.value;if(!v)return;let box=$('#replyText');box.value=(box.value.trim()?box.value.trim()+'\n\n':'')+v;box.focus();box.dispatchEvent(new Event('input'));e.target.value='';setComposerMode('reply');});
// Deep links for agent-to-agent handoffs open the private thread without granting ticket ownership.
let crmInitialUrl=new URL(window.location.href),crmSideId=crmInitialUrl.searchParams.get('side_conversation');if(crmSideId&&/^\d+$/.test(crmSideId)){openSideThread(Number(crmSideId)).catch(e=>console.warn('Side conversation could not be opened:',e));}

})();</script><script id="hck-scroll-boundary-guard-v104">
(function(){
  if(window.__hckScrollBoundaryGuardV104)return;
  window.__hckScrollBoundaryGuardV104=true;
  var selector=[
    '.hck-admin-thread','.hck-customer-history-body','.hc-history-list','.hc-history-items',
    '#messages','.chatbody','.hc-support-transcript','.hc-support-ticket-list',
    '.hc-support-visitor-pane','.hc-support-context-body','.hc-support-history',
    '.hc-support-history-list','.hc-support-customer-history','.hc-ai-conversation-detail',
    '.hc-ai-conversation-messages','.hc-chat-messages','.hc-chat-body',
    '.hc-widget-messages','.hc-bot-messages','#hc-chat-messages','#hcMessages'
  ].join(',');
  function scrollBox(target){
    var node=target&&target.nodeType===1?target:target&&target.parentElement;
    while(node&&node!==document.body&&node!==document.documentElement){
      if(node.matches&&node.matches(selector)){
        var cs=window.getComputedStyle(node);
        var oy=cs.overflowY;
        if((oy==='auto'||oy==='scroll'||node.scrollHeight>node.clientHeight+1)&&node.scrollHeight>node.clientHeight+1)return node;
      }
      node=node.parentElement;
    }
    return null;
  }
  function atTop(el){return el.scrollTop<=1;}
  function atBottom(el){return el.scrollTop+el.clientHeight>=el.scrollHeight-2;}
  document.addEventListener('wheel',function(e){
    if(!e||!e.cancelable||!e.deltaY)return;
    var el=scrollBox(e.target);if(!el)return;
    if((e.deltaY<0&&atTop(el))||(e.deltaY>0&&atBottom(el)))e.preventDefault();
  },{capture:true,passive:false});
  var lastTouchY=null;
  document.addEventListener('touchstart',function(e){
    if(e.touches&&e.touches.length)lastTouchY=e.touches[0].clientY;
  },{capture:true,passive:true});
  document.addEventListener('touchmove',function(e){
    if(!e||!e.cancelable||!e.touches||!e.touches.length||lastTouchY===null)return;
    var y=e.touches[0].clientY,dy=y-lastTouchY;lastTouchY=y;
    if(Math.abs(dy)<0.5)return;
    var el=scrollBox(e.target);if(!el)return;
    /* Finger moving down requests scroll-up; finger moving up requests scroll-down. */
    if((dy>0&&atTop(el))||(dy<0&&atBottom(el)))e.preventDefault();
  },{capture:true,passive:false});
  document.addEventListener('touchend',function(){lastTouchY=null;},{capture:true,passive:true});
  document.addEventListener('touchcancel',function(){lastTouchY=null;},{capture:true,passive:true});
  function apply(){document.querySelectorAll(selector).forEach(function(el){
    if(el.scrollHeight>el.clientHeight+1){
      el.style.overscrollBehaviorY='none';
      el.style.overscrollBehaviorX='none';
      el.style.webkitOverflowScrolling='touch';
    }
  });}
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',apply,{once:true});else apply();
  window.addEventListener('load',apply,{once:true});
})();
</script><?php if (class_exists('HC_Agent_Announcements')) { HC_Agent_Announcements::print_agent_script($nonce, $ajax); } if (class_exists('HC_Agent_Bug_Reports')) { HC_Agent_Bug_Reports::print_agent_script($nonce, $ajax); } if (class_exists('HC_Web_Push')) { HC_Web_Push::print_client_bootstrap(); } ?></body></html><?php
    }
    private static function tables() { global $wpdb; return array($wpdb->prefix.'hc_ai_escalations',$wpdb->prefix.'hc_ai_escalation_messages'); }
    private static function visitor_label($name,$email='') { $name=trim((string)$name); $email=trim((string)$email); if($name==='' || ($email!=='' && strcasecmp($name,$email)===0) || is_email($name)) return 'Customer'; return $name; }
    public static function reset_subject($title,$user_login='',$user_data=null) { if ($user_data && (in_array('hc_support_agent',(array)$user_data->roles,true) || in_array('hc_support_manager',(array)$user_data->roles,true))) return get_option('hc_escalation_reset_subject','Reset your HelpCenter agent password'); return $title; }
    public static function reset_message($message,$key,$user_login,$user_data=null) { if (!$user_data || !(in_array('hc_support_agent',(array)$user_data->roles,true) || in_array('hc_support_manager',(array)$user_data->roles,true))) return $message; $url=add_query_arg(array('key'=>$key,'login'=>$user_login),home_url('/support-agent/reset-password/')); $tpl=get_option('hc_escalation_reset_body',"Hello {name},\n\nUse this secure link to reset your password: {reset_url}\n\nIf you did not request this, ignore this email."); return str_replace(array('{name}','{login}','{email}','{portal}','{reset_url}'),array($user_data->display_name?:$user_login,$user_login,$user_data->user_email,home_url('/support-agent/login/'),$url),$tpl); }

    public static function generate_password() {
        if (!self::supervisor() || !check_ajax_referer('hc_nonce','nonce',false)) wp_send_json_error(array('message'=>'Administrator permission required.'),403);
        wp_send_json_success(array('password'=>wp_generate_password(24,true,true)));
    }

    /**
     * Create a dedicated support-agent account and persist its mandatory manager.
     * Shared by the legacy endpoint and the server-rendered Control Panel.
     */
    public static function create_support_agent_account($input, $actor_id = 0) {
        $input = is_array($input) ? $input : array();
        $actor_id = absint($actor_id);

        $name = sanitize_text_field(wp_unslash($input['name'] ?? ''));
        $email = sanitize_email(wp_unslash($input['email'] ?? ''));
        $login = sanitize_user(wp_unslash($input['login'] ?? ''));
        $login_auto = !empty($input['login_auto']);
        if (!$login) {
            $base = sanitize_user(strtolower(remove_accents($name ?: (strstr($email, '@', true) ?: 'agent'))), true);
            $base = trim(preg_replace('/[^a-z0-9._-]+/', '.', $base), '.-_');
            if (!$base) $base = 'agent';
            $login = $base;
            $n = 1;
            while (username_exists($login)) {
                $login = $base . '.' . $n;
                $n++;
            }
        } elseif ($login_auto && username_exists($login)) {
            $base = $login;
            $n = 1;
            while (username_exists($login)) {
                $login = $base . '.' . $n;
                $n++;
            }
        }

        $mode = sanitize_key(wp_unslash($input['password_mode'] ?? 'auto'));
        if (!in_array($mode, array('auto', 'manual'), true)) $mode = 'auto';
        $pass = $mode === 'manual'
            ? (string) wp_unslash($input['manual_password'] ?? '')
            : (string) wp_unslash($input['password'] ?? '');
        if ($mode === 'auto' && strlen($pass) < 12) {
            $pass = wp_generate_password(24, true, true);
        }

        if (!$login || !validate_username($login) || !is_email($email)
            || strlen($pass) < 12 || username_exists($login) || email_exists($email)) {
            return new WP_Error('invalid_agent_account', 'Please provide a unique Login ID, valid email and a password of at least 12 characters.');
        }

        if (!class_exists('HC_Agent_Team_Management')) {
            return new WP_Error('team_management_unavailable', 'Team management is unavailable. The agent account was not created.');
        }
        $manager_id = absint($input['manager_id'] ?? 0);
        $manager_options = HC_Agent_Team_Management::get_manager_options();
        $valid_manager_ids = array_map('absint', array_column($manager_options, 'id'));
        if (!$manager_id || !in_array($manager_id, $valid_manager_ids, true)) {
            return new WP_Error('manager_required', 'Select an active manager before creating this agent.');
        }

        $id = wp_insert_user(array(
            'user_login' => $login,
            'user_email' => $email,
            'display_name' => $name ?: $login,
            'user_pass' => $pass,
            'role' => 'hc_support_agent',
        ));
        if (is_wp_error($id)) return $id;

        $team_assignment = HC_Agent_Team_Management::assign_agent($id, $manager_id, $actor_id);
        if (is_wp_error($team_assignment)) {
            require_once ABSPATH . 'wp-admin/includes/user.php';

            // This account has not been invited or exposed to the support queues.
            // Its team assignment transaction failed, so there is no support work
            // to release. Suppress only our normal pre-delete force-logout hook;
            // leave all other WordPress deletion hooks intact.
            $pre_delete_callback = array(__CLASS__, 'handle_pre_delete_user');
            $pre_delete_priority = has_action('delete_user', $pre_delete_callback);
            if ($pre_delete_priority !== false) {
                remove_action('delete_user', $pre_delete_callback, $pre_delete_priority);
            }
            try {
                $deleted = wp_delete_user($id);
            } finally {
                if ($pre_delete_priority !== false) {
                    add_action('delete_user', $pre_delete_callback, (int) $pre_delete_priority, 3);
                }
            }

            if (get_userdata($id)) {
                error_log('[HelpCenter Agent Lifecycle] Unpublished agent account #' . absint($id) . ' could not be removed after manager assignment failed: ' . $team_assignment->get_error_message());
                return new WP_Error(
                    'agent_manager_assignment_cleanup_incomplete',
                    'Manager assignment failed and WordPress could not remove the unpublished agent account #' . absint($id) . '. The account was not invited; delete it manually after resolving the WordPress deletion error. ' . $team_assignment->get_error_message()
                );
            }

            return new WP_Error(
                'agent_manager_assignment_failed',
                'The unpublished agent account was removed because the manager could not be assigned. ' . $team_assignment->get_error_message()
            );
        }

        // New agents inherit their manager's team defaults, then the global
        // product default. Save an individual HelpCenter override only when the
        // account-creation form explicitly supplied one.
        $live_capacity_raw = (isset($input['live_capacity']) && !is_array($input['live_capacity']))
            ? trim((string) wp_unslash($input['live_capacity']))
            : '';
        if ($live_capacity_raw !== '') {
            $live_capacity = max(1, min(500, absint($live_capacity_raw)));
            $capacity_saved = false;
            if (function_exists('hck_sync_agent_helpcenter_capacity')) {
                $capacity_saved = hck_sync_agent_helpcenter_capacity($id, $live_capacity);
            }
            if (!$capacity_saved) {
                $capacity_map = json_decode((string) HC_Core::get_setting('hc_ai_support_agent_capacity_json', '{}'), true);
                if (!is_array($capacity_map)) $capacity_map = array();
                $capacity_map[(string) $id] = $live_capacity;
                HC_Core::update_setting('hc_ai_support_agent_capacity_json', wp_json_encode($capacity_map));
            }
        }

        // The dedicated role grants HelpCenter access; do not add this account
        // to the separate staff allow-list as well.
        $subject = get_option('hc_escalation_agent_welcome_subject', 'Your HelpCenter agent account');
        $body = get_option(
            'hc_escalation_agent_welcome_body',
            "Hello {name},\n\nYour HelpCenter agent account has been created.\nLogin ID: {login}\nTemporary password: {password}\nAgent portal: {portal}\n\nPlease sign in and change your password if required."
        );
        $body = str_replace(
            array('{name}', '{login}', '{email}', '{password}', '{portal}'),
            array($name ?: $login, $login, $email, $pass, home_url('/support-agent/login/')),
            $body
        );
        if (strpos(get_option('hc_escalation_agent_welcome_body', ''), '{password}') === false) {
            $body .= "\n\nLogin ID: {$login}\nTemporary password: {$pass}";
        }
        $mail_sent = wp_mail($email, $subject, $body);

        if (class_exists('HC_Realtime')) HC_Realtime::publish_staff_event('agent.profile', array('agent_id' => absint($id)));
        return array(
            'id' => absint($id),
            'login' => $login,
            'account_type' => 'agent',
            'password_mode' => $mode,
            'email_sent' => (bool) $mail_sent,
            'message' => $mail_sent
                ? 'Agent account created and login details emailed.'
                : 'Agent account created, but the invitation email could not be sent. Please check SMTP settings.',
            'temporary_password' => $mode === 'auto' ? $pass : '',
        );
    }

    public static function create_agent() {
        if (!self::supervisor() || !check_ajax_referer('hc_nonce', 'nonce', false)) {
            wp_send_json_error(array('message' => 'Administrator permission required.'), 403);
        }
        $created = self::create_support_agent_account($_POST, get_current_user_id());
        if (is_wp_error($created)) {
            wp_send_json_error(array('message' => $created->get_error_message()), 400);
        }
        wp_send_json_success($created);
    }

    /**
     * Force an agent offline, invalidate every WordPress session and return both
     * products' actionable work. Session destruction happens before ticket
     * release so a failed queue transaction cannot leave the agent signed in.
     */
    public static function force_logout_agent_account($agent_id,$actor_id,$reason) {
        $agent_id=absint($agent_id);
        $user=$agent_id?get_userdata($agent_id):false;
        if (!$user || !(in_array('hc_support_agent',(array)$user->roles,true)
            || in_array('hc_support_manager',(array)$user->roles,true)
            || user_can($user,'hc_agent_portal_access')
            || user_can($user,'hc_manage_ai_escalations')
            || user_can($user,'hck_reply_tickets')
            || user_can($user,'manage_woocommerce')
            || user_can($user,'manage_options')
            || self::user_has_helpcenter_access($agent_id,false))) {
            return new WP_Error('invalid_agent','Support agent account not found.');
        }

        if (self::set_availability_session($agent_id,'offline','admin_force_logout',true)===false) {
            return new WP_Error('availability_transition_failed','The agent could not be marked offline safely. No tickets were changed.');
        }
        if (!function_exists('wp_destroy_all_sessions')) {
            return new WP_Error('session_destroy_unavailable','The agent was marked offline, but WordPress session invalidation is unavailable. Ticket release was not started.');
        }
        wp_destroy_all_sessions($agent_id);
        if (class_exists('HC_Realtime')) {
            HC_Realtime::publish_agent_event($agent_id,'agent.presence',array('available'=>false,'forced_logout'=>true));
        }

        $released=self::release_agent_work_to_queue(
            $agent_id,
            absint($actor_id),
            $reason ? (string)$reason : 'The assigned support agent was force-logged out by a supervisor.'
        );
        if (is_wp_error($released)) {
            return new WP_Error(
                'forced_logout_release_incomplete',
                'The agent is offline and all WordPress sessions have been invalidated, but ticket release failed. The account remains blocked; retry the release or deletion after resolving the database issue. '.$released->get_error_message()
            );
        }
        return $released;
    }

    /** Fail-closed verification for an ambiguous cross-product COMMIT result. */
    private static function verify_agent_work_release_commit($hc_events,$hck_events,$hc_table,$hc_rows,$hck_table,$hck_logs) {
        global $wpdb;
        foreach ((array)$hc_events as $event) {
            $wpdb->last_error='';
            $owner=$wpdb->get_var($wpdb->prepare(
                "SELECT assigned_agent_id FROM {$hc_table} WHERE id=%d",
                (int)$event['ticket_id']
            ));
            if (!empty($wpdb->last_error) || $owner===null || (int)$owner!==0) return false;
            $wpdb->last_error='';
            $message=$wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$hc_rows} WHERE id=%d AND ticket_id=%d",
                (int)$event['message_id'],(int)$event['ticket_id']
            ));
            if (!empty($wpdb->last_error) || (int)$message!==(int)$event['message_id']) return false;
        }
        foreach ((array)$hck_events as $event) {
            $wpdb->last_error='';
            $ticket=$wpdb->get_row($wpdb->prepare(
                "SELECT agent_id,assigned_to FROM {$hck_table} WHERE id=%d",
                (int)$event['ticket_id']
            ));
            if (!empty($wpdb->last_error) || !$ticket || (int)$ticket->agent_id!==0 || (int)$ticket->assigned_to!==0) return false;
            $wpdb->last_error='';
            $log_id=$wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$hck_logs} WHERE id=%d AND ticket_id=%d AND action=%s",
                (int)$event['log_id'],(int)$event['ticket_id'],'agent_transferred'
            ));
            if (!empty($wpdb->last_error) || (int)$log_id!==(int)$event['log_id']) return false;
        }
        return true;
    }

    /** Atomically return an agent's actionable work to both independent product queues. */
    private static function release_agent_work_to_queue($agent_id,$actor_id,$reason,$products=array('helpcenter','hck')) {
        global $wpdb;
        $agent_id=absint($agent_id);
        $actor_id=absint($actor_id);
        $products=array_values(array_unique(array_intersect(array('helpcenter','hck'),(array)$products)));
        if (!$agent_id || !$products) return new WP_Error('invalid_agent_release','Invalid support account or product selection.');
        $release_hc=in_array('helpcenter',$products,true);
        $release_hck=in_array('hck',$products,true);
        if ($release_hc && !class_exists('HC_Live_Support')) {
            return new WP_Error('support_service_unavailable','The HelpCenter assignment service is unavailable.');
        }

        $hc_table=$wpdb->prefix.'hc_ai_escalations';
        $hc_rows=$wpdb->prefix.'hc_ai_escalation_messages';
        $hck_table=$wpdb->prefix.'hck_tickets';
        $hck_logs=$wpdb->prefix.'hck_ticket_logs';
        $has_hck=false;

        if ($release_hck) {
            // A failed SHOW TABLES query must not be mistaken for an uninstalled HCK module.
            $wpdb->last_error='';
            $found_hck=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($hck_table)));
            if (!empty($wpdb->last_error)) {
                return new WP_Error('release_schema_lookup_failed','Could not verify HCK ticket storage. No assignments were changed.');
            }
            $has_hck=$found_hck===$hck_table;
        }

        $required_tables=array();
        if ($release_hc) $required_tables=array_merge($required_tables,array($hc_table,$hc_rows));
        if ($release_hck && $has_hck) $required_tables=array_merge($required_tables,array($hck_table,$hck_logs));
        if (!$required_tables) return array('helpcenter_released'=>0,'hck_released'=>0);
        if (!self::support_tables_are_transactional($required_tables)) {
            return new WP_Error(
                'release_schema_not_transactional',
                'Ticket release requires InnoDB ticket and audit tables for the selected product(s). No assignments were changed.'
            );
        }

        $hc_events=array();
        $hck_events=array();
        $wpdb->last_error='';
        if ($wpdb->query('START TRANSACTION')===false) {
            return new WP_Error('release_transaction_failed','Could not start the selected-product ticket release safely.');
        }

        try {
            if ($release_hc) {
                $wpdb->last_error='';
                $hc_tickets=$wpdb->get_results($wpdb->prepare(
                    "SELECT id,conversation_id,status,queue_started_at,created_at
                     FROM {$hc_table}
                     WHERE assigned_agent_id=%d
                       AND status IN ('queued','active','waiting_agent','waiting_customer','pending_email')
                     ORDER BY id ASC FOR UPDATE",
                    $agent_id
                ));
                if ($hc_tickets===null || !empty($wpdb->last_error)) {
                    throw new Exception('Could not read assigned HelpCenter conversations: '.$wpdb->last_error);
                }
                foreach ((array)$hc_tickets as $ticket) {
                    $queue_status=$ticket->status==='pending_email'?'pending_email':'queued';
                    $queue_start=(string)($ticket->queue_started_at?:$ticket->created_at);
                    $updated=$wpdb->update($hc_table,array(
                        'assigned_agent_id'=>0,
                        'assigned_agent_name'=>'',
                        'status'=>$queue_status,
                        'queue_started_at'=>$queue_start,
                        'last_activity'=>current_time('mysql')
                    ),array(
                        'id'=>(int)$ticket->id,
                        'assigned_agent_id'=>$agent_id,
                        'status'=>(string)$ticket->status
                    ));
                    if ($updated!==1) {
                        throw new Exception('Could not release HelpCenter conversation #'.(int)$ticket->id.': '.(string)$wpdb->last_error);
                    }

                    // Do not let insert_message() start/commit a nested transaction:
                    // pass 'not_required',false,false so the outer transaction owns commit.
                    $message_duplicate=false;
                    $message_id=HC_Live_Support::insert_message(
                        (int)$ticket->id,
                        (int)$ticket->conversation_id,
                        'system',
                        0,
                        'System',
                        $reason,
                        '',
                        $message_duplicate,
                        'not_required',false,false
                    );
                    if (!$message_id) {
                        throw new Exception('Could not record the HelpCenter release event for conversation #'.(int)$ticket->id);
                    }
                    $hc_events[]=array('ticket_id'=>(int)$ticket->id,'message_id'=>(int)$message_id);
                }
            }

            if ($release_hck && $has_hck) {
                $wpdb->last_error='';
                $hck_tickets=$wpdb->get_results($wpdb->prepare(
                    "SELECT id,status,agent_id,assigned_to
                     FROM {$hck_table}
                     WHERE ((agent_id=%d) OR ((agent_id IS NULL OR agent_id=0) AND assigned_to=%d))
                       AND (merged_into IS NULL OR merged_into=0)
                       AND status IN ('open','in_progress','awaiting_reply')
                     ORDER BY id ASC FOR UPDATE",
                    $agent_id,$agent_id
                ));
                if ($hck_tickets===null || !empty($wpdb->last_error)) {
                    throw new Exception('Could not read assigned HCK tickets: '.$wpdb->last_error);
                }
                foreach ((array)$hck_tickets as $ticket) {
                    $updated=$wpdb->query($wpdb->prepare(
                        "UPDATE {$hck_table} SET agent_id=0,assigned_to=0,updated_at=%s
                         WHERE id=%d AND ((agent_id=%d) OR ((agent_id IS NULL OR agent_id=0) AND assigned_to=%d))",
                        current_time('mysql'),(int)$ticket->id,$agent_id,$agent_id
                    ));
                    if ($updated!==1) {
                        throw new Exception('Could not release HCK ticket #'.(int)$ticket->id.': '.(string)$wpdb->last_error);
                    }
                    $log_inserted=$wpdb->insert($hck_logs,array(
                        'ticket_id'=>(int)$ticket->id,
                        'user_id'=>$actor_id,
                        'action'=>'agent_transferred',
                        'details'=>'Returned to the unassigned queue because support permissions for the assigned account were revoked. '.$reason,
                        'created_at'=>current_time('mysql')
                    ));
                    $log_id=$log_inserted===1?(int)$wpdb->insert_id:0;
                    if (!$log_id) {
                        throw new Exception('Could not record the HCK release audit entry for ticket #'.(int)$ticket->id.': '.(string)$wpdb->last_error);
                    }
                    $hck_events[]=array('ticket_id'=>(int)$ticket->id,'log_id'=>$log_id);
                }
            }

            $commit_result=$wpdb->query('COMMIT');
            if ($commit_result===false) {
                $commit_error=(string)$wpdb->last_error;
                $wpdb->query('ROLLBACK');
                if (!self::verify_agent_work_release_commit($hc_events,$hck_events,$hc_table,$hc_rows,$hck_table,$hck_logs)) {
                    throw new Exception('The selected-product release commit could not be confirmed: '.$commit_error);
                }
                error_log('[HelpCenter Agent Access] Ambiguous selected-product release commit was verified for agent '.$agent_id.'.');
            }
        } catch (Throwable $error) {
            $wpdb->query('ROLLBACK');
            error_log('[HelpCenter Agent Access] Product-scoped release failed for account '.$agent_id.': '.$error->getMessage());
            return new WP_Error('release_work_failed','Support work could not be safely returned to the selected product queue(s). '.$error->getMessage());
        }

        foreach ($hc_events as $event) {
            if (class_exists('HC_Realtime')) HC_Realtime::publish_ticket_event($event['ticket_id'],'ticket.transferred',$event['message_id']);
            if (function_exists('hck_cf_live_enqueue_record')) hck_cf_live_enqueue_record('hc_conversation',$event['ticket_id']);
        }
        foreach ($hck_events as $event) {
            if (function_exists('hck_cf_live_enqueue_record')) {
                hck_cf_live_enqueue_record('hck_ticket',$event['ticket_id']);
                hck_cf_live_enqueue_record('hck_log',$event['log_id']);
            }
        }
        if ($hc_events && class_exists('HC_Live_Support')) HC_Live_Support::dispatch_queue();
        if ($hck_events && function_exists('hck_dispatch_unassigned_tickets')) {
            hck_dispatch_unassigned_tickets(20,'agent_permission_revoked');
        }
        if ($hc_events || $hck_events) {
            if (function_exists('hck_request_support_assignment_recovery')) hck_request_support_assignment_recovery(2);
        }
        return array('helpcenter_released'=>count($hc_events),'hck_released'=>count($hck_events));
    }

    /** Does this account currently own any HelpCenter/HCK support identity on this site? */
    private static function is_support_account_for_deletion($user_id,$user=null) {
        $user_id=absint($user_id);
        if (!$user_id) return false;
        $user=$user?:get_userdata($user_id);
        if (!$user) return false;

        if (array_intersect(array('hc_support_agent','hc_support_manager'),(array)($user->roles??array()))) return true;
        foreach (array('hc_agent_portal_access','hc_manage_ai_escalations','hck_reply_tickets','manage_woocommerce') as $capability) {
            if (user_can($user,$capability)) return true;
        }

        // Administrators can be explicitly selected as HelpCenter staff without
        // carrying the dedicated support role. Do not treat every admin as an agent.
        if (class_exists('HC_Core')) {
            $configured=preg_split('/[,;\\s]+/',(string)HC_Core::get_setting('hc_ai_support_agent_ids',''));
            return in_array($user_id,array_map('absint',(array)$configured),true);
        }
        return false;
    }

    /** Stop WordPress's normal deletion flow when ticket release cannot be made safe. */
    private static function abort_agent_account_removal($error,$context) {
        $message=is_wp_error($error)?$error->get_error_message():(string)$error;
        if ($message==='') $message='Support account removal could not be completed safely.';
        error_log('[HelpCenter Agent Lifecycle] '.$context.' stopped: '.$message);
        wp_die(esc_html($message),esc_html__('Support account removal stopped','helpcenter-hck-platform'),array('response'=>500));
    }

    /** Shared pre-delete operation for single-site and network-wide WordPress deletion. */
    private static function prepare_agent_account_departure($user_id,$user=null,$context='wordpress_delete') {
        $user_id=absint($user_id);
        if (!self::is_support_account_for_deletion($user_id,$user)) return true;
        $released=self::force_logout_agent_account(
            $user_id,
            get_current_user_id(),
            'The support account is being removed from WordPress. Its actionable HelpCenter and HCK work was returned to the queues.'
        );
        if (is_wp_error($released)) return $released;
        return true;
    }

    /** Current-site WordPress role/capability metadata key. */
    private static function current_capabilities_meta_key() {
        global $wpdb;
        $prefix=(is_multisite() && method_exists($wpdb,'get_blog_prefix'))
            ? $wpdb->get_blog_prefix(get_current_blog_id())
            : $wpdb->prefix;
        return $prefix.'capabilities';
    }

    public static function handle_user_role_changed($user_id,$role='',$old_roles=array()) {
        // WP_User::set_role() fires remove_user_role before add_user_role and
        // set_user_role. Defer reconciliation so we do not revoke access during
        // the temporary gap between removing the old role and adding the new one.
        self::queue_agent_access_reconcile(absint($user_id));
    }

    public static function handle_user_capability_meta_changed($meta_id,$user_id,$meta_key,$meta_value=null) {
        if ((string)$meta_key!==self::current_capabilities_meta_key()) return;
        // Multiple add/update/delete meta actions can form one role transition.
        // Coalesce them into a single post-write reconciliation.
        self::queue_agent_access_reconcile(absint($user_id));
    }

    /** Remove an explicit HelpCenter allow-list entry when the account's role is no longer eligible. */
    private static function remove_invalid_helpcenter_allowlist_member($user_id,$user) {
        global $wpdb;
        if (!$user_id || !$user || array_intersect(
            array('administrator','editor','author','shop_manager'),
            (array)$user->roles
        )) return true;

        $table=$wpdb->prefix.'hc_settings';
        $wpdb->last_error='';
        $found=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)));
        if (!empty($wpdb->last_error)) return false;
        if ($found!==$table) return true;

        $wpdb->last_error='';
        $raw=$wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM {$table} WHERE setting_key=%s",
            'hc_ai_support_agent_ids'
        ));
        if (!empty($wpdb->last_error)) return false;
        if ($raw===null) return true;
        $ids=array_values(array_unique(array_filter(array_map(
            'absint',preg_split('/[,;\\s]+/',(string)$raw)
        ))));
        if (!in_array($user_id,$ids,true)) return true;

        $clean=implode(',',array_values(array_diff($ids,array($user_id))));
        $saved=$wpdb->update($table,array('setting_value'=>$clean),array('setting_key'=>'hc_ai_support_agent_ids'),array('%s'),array('%s'));
        if ($saved===false) {
            error_log('[HelpCenter Agent Access] Could not remove an ineligible user from the support allow-list: '.$wpdb->last_error);
            return false;
        }
        $wpdb->last_error='';
        $verified=$wpdb->get_var($wpdb->prepare(
            "SELECT setting_value FROM {$table} WHERE setting_key=%s",
            'hc_ai_support_agent_ids'
        ));
        return empty($wpdb->last_error) && (string)$verified===$clean;
    }

    private static function mutate_pending_account_queue($option_name, $user_id, $enqueue, $expected_token = null) {
        global $wpdb;
        $option_name = sanitize_key($option_name);
        $user_id = absint($user_id);
        if ($option_name === '' || !$user_id || !self::support_tables_are_transactional(array($wpdb->options))) {
            error_log('[HelpCenter Agent Lifecycle] Could not update pending account queue; WordPress options storage must support transactions.');
            return false;
        }

        // Create the row once outside the transaction. add_option() is safe when
        // simultaneous requests attempt the same first-time queue creation.
        add_option($option_name, array(), '', 'no');
        if ($wpdb->query('START TRANSACTION') === false) {
            error_log('[HelpCenter Agent Lifecycle] Could not start the pending account queue transaction for ' . $option_name . '.');
            return false;
        }

        $wpdb->last_error = '';
        $raw = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s FOR UPDATE",
            $option_name
        ));
        if ($raw === null || !empty($wpdb->last_error)) {
            $wpdb->query('ROLLBACK');
            error_log('[HelpCenter Agent Lifecycle] Could not lock the pending account queue row for ' . $option_name . '.');
            return false;
        }
        $pending = maybe_unserialize($raw);
        if (!is_array($pending)) {
            $wpdb->query('ROLLBACK');
            error_log('[HelpCenter Agent Lifecycle] Pending account queue ' . $option_name . ' contains malformed data and was preserved for repair.');
            return false;
        }

        $key = (string) $user_id;
        if ($enqueue) {
            // A new token distinguishes a later event for the same account from
            // the retry snapshot currently being processed.
            $pending[$key] = function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : (string) microtime(true);
        } elseif ($expected_token === null || (string) ($pending[$key] ?? '') === (string) $expected_token) {
            unset($pending[$key], $pending[$user_id]);
        }

        $serialized = maybe_serialize($pending);
        $wpdb->last_error = '';
        $saved = $wpdb->update(
            $wpdb->options,
            array('option_value'=>$serialized),
            array('option_name'=>$option_name),
            array('%s'),
            array('%s')
        );
        if ($saved === false || !empty($wpdb->last_error)) {
            $wpdb->query('ROLLBACK');
            error_log('[HelpCenter Agent Lifecycle] Could not save pending account queue ' . $option_name . ': ' . $wpdb->last_error);
            return false;
        }

        $wpdb->last_error = '';
        $verified = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",
            $option_name
        ));
        if (!empty($wpdb->last_error) || (string) $verified !== (string) $serialized) {
            $wpdb->query('ROLLBACK');
            error_log('[HelpCenter Agent Lifecycle] Pending account queue verification failed for ' . $option_name . '.');
            return false;
        }
        if ($wpdb->query('COMMIT') === false) {
            $wpdb->query('ROLLBACK');
            error_log('[HelpCenter Agent Lifecycle] Pending account queue commit failed for ' . $option_name . '.');
            return false;
        }

        wp_cache_delete($option_name, 'options');
        wp_cache_delete('alloptions', 'options');
        wp_cache_delete('notoptions', 'options');
        return true;
    }

    private static function queue_agent_access_reconcile($user_id) {
        $user_id=absint($user_id);
        if (!$user_id) return false;
        if (!self::mutate_pending_account_queue('hc_agent_access_reconcile_pending',$user_id,true)) return false;
        if (!wp_next_scheduled('hc_agent_access_reconcile')) {
            wp_schedule_single_event(time()+60,'hc_agent_access_reconcile');
        }
        return true;
    }

    public static function schedule_agent_access_reconcile_retry() {
        $pending=get_option('hc_agent_access_reconcile_pending',array());
        if (is_array($pending) && $pending && !wp_next_scheduled('hc_agent_access_reconcile')) {
            wp_schedule_single_event(time()+60,'hc_agent_access_reconcile');
        }
    }

    public static function retry_agent_access_reconcile() {
        $option_name='hc_agent_access_reconcile_pending';
        $pending=get_option($option_name,array());
        if (!is_array($pending) || !$pending) return;
        foreach ($pending as $raw_id=>$queued_at) {
            $user_id=absint($raw_id);
            if (!$user_id || self::reconcile_user_support_access($user_id,'permission_revocation_retry')) {
                if ($user_id) self::mutate_pending_account_queue($option_name,$user_id,false,$queued_at);
            }
        }
        $remaining=get_option($option_name,array());
        if (is_array($remaining) && $remaining && !wp_next_scheduled('hc_agent_access_reconcile')) {
            wp_schedule_single_event(time()+300,'hc_agent_access_reconcile');
        }
    }

    /**
     * Reconcile only after WordPress has saved the new current-site capabilities.
     * The HelpCenter and HCK access decisions are independent: losing one product
     * never logs the user out of the other product or releases its assignments.
     */
    public static function reconcile_user_support_access($user_id,$source='permission_change') {
        global $wpdb;
        $user_id=absint($user_id);
        if (!$user_id) return true;
        $user=get_userdata($user_id);
        if (!$user) return true;

        $has_helpcenter=self::user_has_helpcenter_access($user_id,false);
        $has_hck=function_exists('hck_user_is_agent') ? hck_user_is_agent($user_id) : (
            user_can($user,'hck_reply_tickets')
            || user_can($user,'hc_manage_ai_escalations')
            || user_can($user,'manage_woocommerce')
            || user_can($user,'manage_options')
        );

        if (!$has_helpcenter && !self::remove_invalid_helpcenter_allowlist_member($user_id,$user)) {
            self::queue_agent_access_reconcile($user_id);
            return false;
        }

        $products=array();
        if (!$has_helpcenter) {
            $presence=$wpdb->prefix.'hc_ai_support_presence';
            $wpdb->last_error='';
            $presence_exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($presence)));
            if (!empty($wpdb->last_error)) {
                error_log('[HelpCenter Agent Access] Could not verify presence storage for account '.$user_id.': '.$wpdb->last_error);
                self::queue_agent_access_reconcile($user_id);
                return false;
            }
            $has_presence=false;
            if ($presence_exists===$presence) {
                $wpdb->last_error='';
                $has_presence=$wpdb->get_var($wpdb->prepare("SELECT user_id FROM {$presence} WHERE user_id=%d",$user_id));
                if (!empty($wpdb->last_error)) {
                    error_log('[HelpCenter Agent Access] Could not read presence for account '.$user_id.': '.$wpdb->last_error);
                    self::queue_agent_access_reconcile($user_id);
                    return false;
                }
            }

            $hc_table=$wpdb->prefix.'hc_ai_escalations';
            $wpdb->last_error='';
            $hc_exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($hc_table)));
            if (!empty($wpdb->last_error)) {
                error_log('[HelpCenter Agent Access] Could not verify HelpCenter ticket storage for account '.$user_id.': '.$wpdb->last_error);
                self::queue_agent_access_reconcile($user_id);
                return false;
            }
            $has_hc_work=false;
            if ($hc_exists===$hc_table) {
                $wpdb->last_error='';
                $has_hc_work=$wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM {$hc_table}
                     WHERE assigned_agent_id=%d
                       AND status IN ('queued','active','waiting_agent','waiting_customer','pending_email')
                     ORDER BY id ASC LIMIT 1",
                    $user_id
                ));
                if (!empty($wpdb->last_error)) {
                    error_log('[HelpCenter Agent Access] Could not check HelpCenter assignments for account '.$user_id.': '.$wpdb->last_error);
                    self::queue_agent_access_reconcile($user_id);
                    return false;
                }
            }
            // Presence is the shared availability signal used by both product dispatchers.
            // HelpCenter eligibility already rejects this account after its access is revoked.
            // Preserve shared presence and the HCK session when HCK access remains, otherwise
            // the HCK dispatcher would also stop offering new tickets to this HCK-capable agent.
            if ($has_presence || $has_hc_work) {
                $products[]='helpcenter';
                if (!$has_hck) {
                    if (self::set_availability_session($user_id,'offline','permission_revoked',true)===false) {
                        self::queue_agent_access_reconcile($user_id);
                        return false;
                    }
                    if (class_exists('HC_Realtime')) {
                        HC_Realtime::publish_agent_event($user_id,'agent.presence',array('available'=>false,'permission_revoked'=>true));
                    }
                }
            }
        }

        if (!$has_hck) {
            $hck_table=$wpdb->prefix.'hck_tickets';
            $wpdb->last_error='';
            $hck_exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($hck_table)));
            if (!empty($wpdb->last_error)) {
                error_log('[HelpCenter Agent Access] Could not verify HCK ticket storage for account '.$user_id.': '.$wpdb->last_error);
                self::queue_agent_access_reconcile($user_id);
                return false;
            }
            if ($hck_exists===$hck_table) {
                $wpdb->last_error='';
                $has_hck_work=$wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM {$hck_table}
                     WHERE ((agent_id=%d) OR ((agent_id IS NULL OR agent_id=0) AND assigned_to=%d))
                       AND (merged_into IS NULL OR merged_into=0)
                       AND status IN ('open','in_progress','awaiting_reply')
                     ORDER BY id ASC LIMIT 1",
                    $user_id,$user_id
                ));
                if (!empty($wpdb->last_error)) {
                    error_log('[HelpCenter Agent Access] Could not check HCK assignments for account '.$user_id.': '.$wpdb->last_error);
                    self::queue_agent_access_reconcile($user_id);
                    return false;
                }
                if ($has_hck_work) $products[]='hck';
            }
        }

        if (!$products) return true;

        // The capability change already denies new requests. If neither product
        // remains enabled, also invalidate existing WordPress sessions.
        if (!$has_helpcenter && !$has_hck && function_exists('wp_destroy_all_sessions')) {
            wp_destroy_all_sessions($user_id);
        }

        $released=self::release_agent_work_to_queue(
            $user_id,
            get_current_user_id(),
            'The account lost support permissions for '.implode(' and ',$products).'. Its actionable work was returned to the corresponding queue.',
            $products
        );
        if (is_wp_error($released)) {
            error_log('[HelpCenter Agent Access] Permission revocation work release failed for account '.$user_id.': '.$released->get_error_message());
            self::queue_agent_access_reconcile($user_id);
            return false;
        }

        return true;
    }

    public static function handle_pre_delete_user($user_id,$reassign=null,$user=null) {
        $result=self::prepare_agent_account_departure($user_id,$user,'delete_user');
        if (is_wp_error($result)) self::abort_agent_account_removal($result,'delete_user');
    }

    public static function handle_pre_network_delete_user($user_id,$user=null) {
        $result=self::prepare_agent_account_departure($user_id,$user,'wpmu_delete_user');
        if (is_wp_error($result)) self::abort_agent_account_removal($result,'wpmu_delete_user');
    }

    /**
     * A multisite blog removal is not a network account deletion. Revoke support
     * availability and release this site's workload without destroying login
     * sessions for the same user on other sites in the network.
     */
    public static function handle_remove_user_from_blog($user_id,$blog_id,$reassign=0) {
        if (!is_multisite() || absint($blog_id)!==get_current_blog_id()) return;
        $user_id=absint($user_id);
        $user=get_userdata($user_id);
        if (!self::is_support_account_for_deletion($user_id,$user)) return;

        if (self::set_availability_session($user_id,'offline','admin_site_removal',true)===false) {
            self::abort_agent_account_removal(new WP_Error('site_removal_offline_failed','Support availability could not be closed safely.'),'remove_user_from_blog');
        }
        $released=self::release_agent_work_to_queue(
            $user_id,
            get_current_user_id(),
            'The support account was removed from this WordPress site. Its active work was returned to this site’s queues.'
        );
        if (is_wp_error($released)) self::abort_agent_account_removal($released,'remove_user_from_blog');

        // This is a site-local operational cleanup. Historical transcript, ticket,
        // bug-report, audit and availability-time ownership is intentionally retained.
        if (!self::cleanup_deleted_agent_account($user_id)) {
            self::queue_deleted_agent_cleanup($user_id);
            self::abort_agent_account_removal(new WP_Error('site_cleanup_incomplete','Support work was released, but site-specific agent routing data could not be cleaned. The user was not removed; resolve the logged database error and retry.'),'remove_user_from_blog');
        }
    }

    public static function handle_deleted_user($user_id,$reassign=null,$user=null) {
        $user_id=absint($user_id);
        if (!$user_id || !self::is_support_account_for_deletion($user_id,$user)) return;
        if (!self::cleanup_deleted_agent_account($user_id)) self::queue_deleted_agent_cleanup($user_id);
    }

    /** Remove only active routing references; never rewrite closed ticket/audit attribution. */
    public static function cleanup_deleted_agent_account($user_id) {
        global $wpdb;
        $user_id=absint($user_id);
        if (!$user_id) return false;

        // Close any private side thread whose other participant no longer exists.
        $tables=self::workspace_table_names();
        $sides=$tables['sides'];
        $wpdb->last_error='';
        $side_exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($sides)));
        if (!empty($wpdb->last_error)) {
            error_log('[HelpCenter Agent Lifecycle] Could not verify side-conversation storage: '.$wpdb->last_error);
            return false;
        }
        if ($side_exists===$sides) {
            $wpdb->last_error='';
            $closed=$wpdb->query($wpdb->prepare(
                "UPDATE {$sides} SET status='closed',updated_at=%s
                 WHERE status='open' AND (created_by=%d OR recipient_id=%d)",
                current_time('mysql'),$user_id,$user_id
            ));
            if ($closed===false) {
                error_log('[HelpCenter Agent Lifecycle] Could not close side conversations for deleted agent '.$user_id.': '.$wpdb->last_error);
                return false;
            }
        }

        // Presence is operational state, not a historical record.
        $presence=$wpdb->prefix.'hc_ai_support_presence';
        $wpdb->last_error='';
        $presence_exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($presence)));
        if (!empty($wpdb->last_error)) {
            error_log('[HelpCenter Agent Lifecycle] Could not verify support presence storage: '.$wpdb->last_error);
            return false;
        }
        if ($presence_exists===$presence) {
            $wpdb->last_error='';
            if ($wpdb->query($wpdb->prepare("DELETE FROM {$presence} WHERE user_id=%d",$user_id))===false) {
                error_log('[HelpCenter Agent Lifecycle] Could not remove stale agent presence: '.$wpdb->last_error);
                return false;
            }
        }

        // Clear the site-local allow-list and HelpCenter capacity override with
        // read-after-write verification. HC_Core::update_setting() has no result.
        $settings=$wpdb->prefix.'hc_settings';
        $wpdb->last_error='';
        $settings_exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($settings)));
        if (!empty($wpdb->last_error)) {
            error_log('[HelpCenter Agent Lifecycle] Could not verify HelpCenter settings storage: '.$wpdb->last_error);
            return false;
        }
        if ($settings_exists===$settings) {
            $keys=array(
                'hc_ai_support_agent_ids'=>'ids',
                'hc_ai_support_agent_capacity_json'=>'capacity'
            );
            foreach ($keys as $key=>$kind) {
                $wpdb->last_error='';
                $raw=$wpdb->get_var($wpdb->prepare("SELECT setting_value FROM {$settings} WHERE setting_key=%s",$key));
                if (!empty($wpdb->last_error)) {
                    error_log('[HelpCenter Agent Lifecycle] Could not read '.$key.' during account cleanup: '.$wpdb->last_error);
                    return false;
                }
                if ($raw===null) continue;
                if ($kind==='ids') {
                    $ids=array_values(array_unique(array_filter(array_map('absint',preg_split('/[,;\\s]+/',(string)$raw)))));
                    $clean=implode(',',array_values(array_diff($ids,array($user_id))));
                } else {
                    $map=json_decode((string)$raw,true);
                    if (!is_array($map)) {
                        error_log('[HelpCenter Agent Lifecycle] Capacity map is malformed; left unchanged for manual repair.');
                        return false;
                    }
                    unset($map[(string)$user_id],$map[$user_id]);
                    $clean=wp_json_encode($map);
                }
                $saved=$wpdb->update($settings,array('setting_value'=>$clean),array('setting_key'=>$key),array('%s'),array('%s'));
                if ($saved===false) {
                    error_log('[HelpCenter Agent Lifecycle] Could not save '.$key.' during account cleanup: '.$wpdb->last_error);
                    return false;
                }
                $wpdb->last_error='';
                $verified=$wpdb->get_var($wpdb->prepare("SELECT setting_value FROM {$settings} WHERE setting_key=%s",$key));
                if (!empty($wpdb->last_error) || (string)$verified!==(string)$clean) {
                    error_log('[HelpCenter Agent Lifecycle] Read-after-write verification failed for '.$key.'.');
                    return false;
                }
            }
        }

        if (class_exists('HC_Agent_Announcements')
            && !HC_Agent_Announcements::cleanup_deleted_agent_account($user_id)) return false;
        if (class_exists('HC_Web_Push')
            && !HC_Web_Push::cleanup_deleted_agent_account($user_id)) return false;

        return true;
    }

    private static function queue_deleted_agent_cleanup($user_id) {
        $user_id=absint($user_id);
        if (!$user_id) return false;
        if (!self::mutate_pending_account_queue('hc_agent_deleted_account_cleanup_pending',$user_id,true)) return false;
        if (!wp_next_scheduled('hc_agent_cleanup_deleted_accounts')) {
            wp_schedule_single_event(time()+60,'hc_agent_cleanup_deleted_accounts');
        }
        return true;
    }

    public static function schedule_deleted_agent_cleanup_retry() {
        $pending=get_option('hc_agent_deleted_account_cleanup_pending',array());
        if (is_array($pending) && $pending && !wp_next_scheduled('hc_agent_cleanup_deleted_accounts')) {
            wp_schedule_single_event(time()+60,'hc_agent_cleanup_deleted_accounts');
        }
    }

    public static function retry_deleted_agent_cleanup() {
        $option_name='hc_agent_deleted_account_cleanup_pending';
        $pending=get_option($option_name,array());
        if (!is_array($pending) || !$pending) return;
        foreach ($pending as $raw_id=>$queued_at) {
            $user_id=absint($raw_id);
            if (!$user_id || self::cleanup_deleted_agent_account($user_id)) {
                if ($user_id) self::mutate_pending_account_queue($option_name,$user_id,false,$queued_at);
            }
        }
        $remaining=get_option($option_name,array());
        if (is_array($remaining) && $remaining && !wp_next_scheduled('hc_agent_cleanup_deleted_accounts')) {
            wp_schedule_single_event(time()+300,'hc_agent_cleanup_deleted_accounts');
        }
    }

    /**
     * Shared account-management service used by the classic endpoint and the
     * server-rendered Control Panel. Team managers may change only their own
     * direct reports; destructive/account-security actions remain admin-only.
     */
    public static function manage_agent_account($id, $task, $input = array(), $actor_id = 0) {
        $id = absint($id);
        $task = sanitize_key($task);
        $input = is_array($input) ? $input : array();
        $actor_id = absint($actor_id ?: get_current_user_id());
        $user = $id ? get_userdata($id) : false;
        if (!$user || !(in_array('hc_support_agent', (array) $user->roles, true)
            || in_array('hc_support_manager', (array) $user->roles, true)
            || user_can($user, 'hc_agent_portal_access')
            || user_can($user, 'hc_manage_ai_escalations')
            || user_can($user, 'hck_reply_tickets'))) {
            return new WP_Error('agent_not_found', 'Support agent or manager not found.');
        }

        $is_admin = current_user_can('manage_options');
        if (!$is_admin) {
            if (!self::supervisor()
                || $id === get_current_user_id()
                || in_array('hc_support_manager', (array) $user->roles, true)) {
                return new WP_Error('agent_action_forbidden', 'Only a site administrator can change another manager or modify their own support account.');
            }
            if (!class_exists('HC_Agent_Team_Management')) {
                return new WP_Error('team_management_unavailable', 'Team permissions could not be verified.');
            }
            $team = HC_Agent_Team_Management::agents_for_manager(get_current_user_id());
            $team_ids = array_map('absint', wp_list_pluck((array) $team, 'ID'));
            if (!in_array($id, $team_ids, true)) {
                return new WP_Error('agent_outside_manager_team', 'You can manage only agents assigned to your own team.');
            }
            if (in_array($task, array('force_logout', 'reset_password', 'rename', 'delete'), true)) {
                return new WP_Error('administrator_required', 'Only a site administrator can perform this account-security action.');
            }
        }

        $task_input = function($key, $default = '') use ($input) {
            return isset($input[$key]) ? wp_unslash($input[$key]) : $default;
        };

        if ($task === 'availability') {
            $on = absint($task_input('available', 0)) ? 1 : 0;
            if (self::set_availability_session($id, $on ? 'available' : 'offline', 'admin') === false) {
                return new WP_Error('availability_update_failed', 'Agent availability and session tracking could not be updated.');
            }
            if ($on) {
                if (class_exists('HC_Live_Support')) HC_Live_Support::dispatch_queue();
                if (function_exists('hck_dispatch_unassigned_tickets')) {
                    hck_dispatch_unassigned_tickets(20, 'admin_availability_enable');
                }
            }
            if (class_exists('HC_Realtime')) {
                HC_Realtime::publish_agent_event($id, 'agent.presence', array('available' => (bool) $on));
            }
            return array('message' => $on ? 'Agent marked available.' : 'Agent marked offline.');
        }

        if ($task === 'capacity') {
            $cap = max(1, min(500, absint($task_input('capacity', 1))));
            if (function_exists('hck_sync_agent_helpcenter_capacity')) {
                if (!hck_sync_agent_helpcenter_capacity($id, $cap)) {
                    return new WP_Error('helpcenter_capacity_failed', 'HelpCenter conversation capacity could not be saved.');
                }
            } else {
                $map = json_decode((string) HC_Core::get_setting('hc_ai_support_agent_capacity_json', '{}'), true);
                if (!is_array($map)) $map = array();
                $map[(string) $id] = $cap;
                HC_Core::update_setting('hc_ai_support_agent_capacity_json', wp_json_encode($map));
            }
            if (class_exists('HC_Realtime')) HC_Realtime::publish_staff_event('agent.workload', array('agent_id' => $id, 'product' => 'helpcenter'));
            return array('message' => 'HelpCenter individual capacity override saved.');
        }

        if ($task === 'reset_capacity') {
            if (!function_exists('hck_clear_agent_helpcenter_capacity_override')
                || !hck_clear_agent_helpcenter_capacity_override($id)) {
                return new WP_Error('helpcenter_capacity_reset_failed', 'The HelpCenter individual override could not be cleared.');
            }
            if (class_exists('HC_Realtime')) HC_Realtime::publish_staff_event('agent.workload', array('agent_id' => $id, 'product' => 'helpcenter'));
            return array('message' => 'HelpCenter capacity now inherits the manager/team default or global default.');
        }

        if ($task === 'hck_capacity') {
            if (!function_exists('hck_sync_agent_ticket_capacity')) {
                return new WP_Error('hck_capacity_unavailable', 'HCK Ticket capacity service is unavailable. No capacity was changed.');
            }
            $cap = max(1, min(500, absint($task_input('capacity', 1))));
            if (!hck_sync_agent_ticket_capacity($id, $cap)) {
                return new WP_Error('hck_capacity_failed', 'HCK Ticket capacity could not be saved.');
            }
            if (class_exists('HC_Realtime')) HC_Realtime::publish_staff_event('agent.workload', array('agent_id' => $id, 'product' => 'hck'));
            return array('message' => 'HCK Ticket individual capacity override saved.');
        }

        if ($task === 'reset_hck_capacity') {
            if (!function_exists('hck_clear_agent_ticket_capacity_override')
                || !hck_clear_agent_ticket_capacity_override($id)) {
                return new WP_Error('hck_capacity_reset_failed', 'The HCK Ticket individual override could not be cleared.');
            }
            if (class_exists('HC_Realtime')) HC_Realtime::publish_staff_event('agent.workload', array('agent_id' => $id, 'product' => 'hck'));
            return array('message' => 'HCK Ticket capacity now inherits the manager/team default or global default.');
        }

        if ($task === 'force_logout') {
            if (!$is_admin) return new WP_Error('administrator_required', 'Only a site administrator can force logout a support account.');
            $released = self::force_logout_agent_account(
                $id,
                $actor_id,
                'This ticket was returned to the support queue by an administrator.'
            );
            if (is_wp_error($released)) return $released;
            if (class_exists('HC_Realtime')) {
                HC_Realtime::publish_agent_event($id, 'agent.presence', array('available' => false, 'forced_logout' => true));
                HC_Realtime::publish_staff_event('agent.workload', array('agent_id' => $id));
            }
            return array('message' => 'Agent logged out and assigned work returned to its product queues.');
        }

        if ($task === 'reset_password') {
            if (!$is_admin) return new WP_Error('administrator_required', 'Only a site administrator can reset a support account password.');
            $reset = retrieve_password($user->user_login);
            if (is_wp_error($reset)) return $reset;
            return array('message' => 'Password reset email requested for the agent.');
        }

        if ($task === 'rename') {
            if (!$is_admin) return new WP_Error('administrator_required', 'Only a site administrator can edit support account identity details.');
            $name = sanitize_text_field($task_input('name'));
            $email = sanitize_email($task_input('email'));
            if (!$name || !is_email($email)) return new WP_Error('invalid_agent_identity', 'Enter a valid name and email.');
            $email_owner = email_exists($email);
            if ($email_owner && (int) $email_owner !== $id) return new WP_Error('agent_email_in_use', 'That email address belongs to another WordPress user.');
            $result = wp_update_user(array('ID' => $id, 'display_name' => $name, 'user_email' => $email));
            if (is_wp_error($result)) return $result;
            if (class_exists('HC_Realtime')) HC_Realtime::publish_staff_event('agent.profile', array('agent_id' => $id));
            return array('message' => 'Support account identity details updated.');
        }

        return new WP_Error('unknown_agent_action', 'Unknown agent action.');
    }

    public static function manage_agent() {
        if (!self::supervisor() || !check_ajax_referer('hc_nonce', 'nonce', false)) {
            wp_send_json_error(array('message' => 'Administrator permission required.'), 403);
        }
        $id = absint($_POST['agent_id'] ?? 0);
        $task = sanitize_key(wp_unslash($_POST['task'] ?? ''));
        $result = self::manage_agent_account($id, $task, $_POST, get_current_user_id());
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()), 400);
        }
        wp_send_json_success(is_array($result) ? $result : array('message' => 'Agent details updated.'));
    }

    public static function get_agent_directory_data($allowed_agent_ids = null) {
        global $wpdb;
        $agent_ids=self::eligible_support_agent_ids();
        if (is_array($allowed_agent_ids)) {
            $allowed_agent_ids = array_values(array_unique(array_filter(array_map('absint', $allowed_agent_ids))));
            $agent_ids = array_values(array_intersect($agent_ids, $allowed_agent_ids));
        }
        $users=$agent_ids?get_users(array('include'=>$agent_ids,'orderby'=>'display_name','order'=>'ASC','number'=>500)):array();
        $presence=$wpdb->prefix.'hc_ai_support_presence';

        // Only aggregate counts are exposed here. Ticket subjects, customer details
        // and transcripts remain inside their existing authorized product workspaces.
        $directory_ids=array_values(array_unique(array_filter(array_map(function($user){return absint($user->ID);},(array)$users))));
        $manager_assignments=class_exists('HC_Agent_Team_Management')?HC_Agent_Team_Management::manager_assignments_for_users($directory_ids):array();
        $queue_states=class_exists('HC_Agent_Team_Management')?HC_Agent_Team_Management::queue_states_for_users($directory_ids):array();
        $ticket_overviews=array();
        foreach($directory_ids as $directory_id){
            $ticket_overviews[$directory_id]=array(
                'helpcenter'=>array('available'=>false,'total'=>0,'active'=>0,'waiting'=>0,'resolved'=>0),
                'hck'=>array('available'=>false,'total'=>0,'active'=>0,'waiting'=>0,'resolved'=>0)
            );
        }
        if($directory_ids){
            $marks=implode(',',array_fill(0,count($directory_ids),'%d'));

            $hc_table=$wpdb->prefix.'hc_ai_escalations';
            $wpdb->last_error='';
            $hc_exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($hc_table)));
            if($hc_exists===$hc_table && empty($wpdb->last_error)){
                $hc_sql="SELECT assigned_agent_id AS agent_id,status,COUNT(*) AS total FROM {$hc_table}
                    WHERE assigned_agent_id IN ({$marks}) GROUP BY assigned_agent_id,status";
                $wpdb->last_error='';
                $hc_rows=$wpdb->get_results($wpdb->prepare($hc_sql,$directory_ids),ARRAY_A);
                if(empty($wpdb->last_error) && is_array($hc_rows)){
                    foreach($directory_ids as $directory_id) $ticket_overviews[$directory_id]['helpcenter']['available']=true;
                    foreach($hc_rows as $row){
                        $agent_id=absint($row['agent_id']??0);
                        $status=sanitize_key($row['status']??'');
                        $count=max(0,(int)($row['total']??0));
                        if(!isset($ticket_overviews[$agent_id]))continue;
                        $ticket_overviews[$agent_id]['helpcenter']['total']+=$count;
                        if(in_array($status,array('active','waiting_agent'),true))$ticket_overviews[$agent_id]['helpcenter']['active']+=$count;
                        elseif(in_array($status,array('waiting_customer','pending_email'),true))$ticket_overviews[$agent_id]['helpcenter']['waiting']+=$count;
                        elseif(in_array($status,array('resolved','closed','archived','converted'),true))$ticket_overviews[$agent_id]['helpcenter']['resolved']+=$count;
                    }
                } else {
                    error_log('[HelpCenter Agent Directory] HelpCenter record totals are unavailable because the aggregate query failed.');
                }
            }

            $hck_table=$wpdb->prefix.'hck_tickets';
            $wpdb->last_error='';
            $hck_exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($hck_table)));
            if($hck_exists===$hck_table && empty($wpdb->last_error)){
                $hck_sql="SELECT CASE WHEN agent_id IS NOT NULL AND agent_id<>0 THEN agent_id ELSE assigned_to END AS agent_id,status,COUNT(*) AS total
                    FROM {$hck_table}
                    WHERE ((agent_id IN ({$marks})) OR ((agent_id IS NULL OR agent_id=0) AND assigned_to IN ({$marks})))
                      AND (merged_into IS NULL OR merged_into=0)
                    GROUP BY CASE WHEN agent_id IS NOT NULL AND agent_id<>0 THEN agent_id ELSE assigned_to END,status";
                $wpdb->last_error='';
                $hck_rows=$wpdb->get_results($wpdb->prepare($hck_sql,array_merge($directory_ids,$directory_ids)),ARRAY_A);
                if(empty($wpdb->last_error) && is_array($hck_rows)){
                    foreach($directory_ids as $directory_id) $ticket_overviews[$directory_id]['hck']['available']=true;
                    foreach($hck_rows as $row){
                        $agent_id=absint($row['agent_id']??0);
                        $status=sanitize_key($row['status']??'');
                        $count=max(0,(int)($row['total']??0));
                        if(!isset($ticket_overviews[$agent_id]))continue;
                        $ticket_overviews[$agent_id]['hck']['total']+=$count;
                        if(in_array($status,array('open','in_progress'),true))$ticket_overviews[$agent_id]['hck']['active']+=$count;
                        elseif($status==='awaiting_reply')$ticket_overviews[$agent_id]['hck']['waiting']+=$count;
                        elseif(in_array($status,array('resolved','closed'),true))$ticket_overviews[$agent_id]['hck']['resolved']+=$count;
                    }
                } else {
                    error_log('[HelpCenter Agent Directory] HCK record totals are unavailable because the aggregate query failed.');
                }
            }
        }

        $capacity_map=json_decode((string)HC_Core::get_setting('hc_ai_support_agent_capacity_json','{}'),true);
        if(!is_array($capacity_map))$capacity_map=array();
        $out=array();
        foreach($users as $u){
            $manager_id=class_exists('HC_Agent_Team_Management') && in_array('hc_support_agent',(array)$u->roles,true) ? (int)($manager_assignments[(int)$u->ID]??0) : 0;
            $manager_user=$manager_id?get_userdata($manager_id):false;
            $pr=$wpdb->get_row($wpdb->prepare("SELECT is_available,last_seen FROM {$presence} WHERE user_id=%d",$u->ID),ARRAY_A);
            $online=!empty($pr['is_available'])&&self::is_presence_fresh($pr['last_seen']??'');
            $active=function_exists('hck_get_agent_helpcenter_workload_count')
                ? hck_get_agent_helpcenter_workload_count((int)$u->ID)
                : (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}hc_ai_escalations WHERE assigned_agent_id=%d AND status IN ('active','waiting_agent')",$u->ID));
            $capacity=function_exists('hck_get_agent_helpcenter_capacity')
                ? hck_get_agent_helpcenter_capacity((int)$u->ID)
                : max(1,min(500,absint($capacity_map[(string)$u->ID]??1)));
            $hc_capacity_available=is_numeric($capacity) && (int)$capacity>=1 && (int)$capacity<=500;
            if(!$hc_capacity_available) $capacity=null;
            $workload_available=is_numeric($active) && (int)$active>=0 && (int)$active<PHP_INT_MAX && $hc_capacity_available;
            if(!$workload_available) $active=null;
            $hck_active=function_exists('hck_get_agent_ticket_workload_count') ? hck_get_agent_ticket_workload_count((int)$u->ID) : null;
            $hck_capacity=function_exists('hck_get_agent_ticket_capacity') ? hck_get_agent_ticket_capacity((int)$u->ID) : 15;
            $hck_capacity_available=is_numeric($hck_capacity) && (int)$hck_capacity>=1 && (int)$hck_capacity<=500;
            if(!$hck_capacity_available) $hck_capacity=null;
            $hck_workload_available=is_numeric($hck_active) && (int)$hck_active>=0 && (int)$hck_active<PHP_INT_MAX && $hck_capacity_available;
            if(!$hck_workload_available) $hck_active=null;
            $out[]=array(
                'id'=>(int)$u->ID,
                'role'=>in_array('hc_support_manager',(array)$u->roles,true)?'manager':'agent',
                'manager_id'=>$manager_id,
                'manager_name'=>$manager_user?($manager_user->display_name?:$manager_user->user_login):'',
                'queue'=>array(
                    'helpcenter'=>$queue_states[(int)$u->ID]['helpcenter']??array('excluded'=>false),
                    'hck'=>$queue_states[(int)$u->ID]['hck']??array('excluded'=>false),
                ),
                'name'=>$u->display_name?:$u->user_login,
                'email'=>$u->user_email,
                'login'=>$u->user_login,
                'registered'=>(string)$u->user_registered,
                'last_seen'=>(string)($pr['last_seen']??''),
                'online'=>$online,
                'active'=>$active,
                'workload_available'=>$workload_available,
                'capacity'=>$capacity,
                'helpcenter_active'=>$active,
                'helpcenter_capacity'=>$capacity,
                'helpcenter_workload_available'=>$workload_available,
                'helpcenter_capacity_available'=>$hc_capacity_available,
                'hck_active'=>$hck_active,
                'hck_capacity'=>$hck_capacity,
                'hck_workload_available'=>$hck_workload_available,
                'hck_capacity_available'=>$hck_capacity_available,
                'tickets'=>$ticket_overviews[(int)$u->ID]??array(
                    'helpcenter'=>array('available'=>false,'total'=>0,'active'=>0,'waiting'=>0,'resolved'=>0),
                    'hck'=>array('available'=>false,'total'=>0,'active'=>0,'waiting'=>0,'resolved'=>0)
                )
            );
        }
        return array('agents'=>$out,'count'=>count($out));
    }

    public static function agent_directory() {
        if (!self::supervisor() || !check_ajax_referer('hc_nonce', 'nonce', false)) {
            wp_send_json_error(array('message'=>'Administrator permission required.'), 403);
        }
        $allowed_ids = null;
        if (!current_user_can('manage_options')) {
            $allowed_ids = array();
            if (class_exists('HC_Agent_Team_Management')) {
                $team = HC_Agent_Team_Management::agents_for_manager(get_current_user_id());
                $allowed_ids = array_values(array_unique(array_filter(array_map('absint', wp_list_pluck((array) $team, 'ID')))));
            }
        }
        wp_send_json_success(self::get_agent_directory_data($allowed_ids));
    }
    /**
     * Delete one Support Agent from a classic POST workflow. Assigned work is
     * returned through the same release path as force logout before deletion.
     */
    public static function delete_support_agent_account($agent_id, $actor_id = 0) {
        global $wpdb;
        $agent_id = absint($agent_id);
        $actor_id = absint($actor_id ?: get_current_user_id());
        $user = $agent_id ? get_userdata($agent_id) : false;
        if (!$user || !in_array('hc_support_agent', (array) $user->roles, true)) {
            return new WP_Error('agent_not_found', 'Support Agent account not found. Managers must be removed through Teams & Management.');
        }
        if ($agent_id === $actor_id) {
            return new WP_Error('self_delete_forbidden', 'You cannot delete the account you are currently using.');
        }

        if (class_exists('HC_Agent_Team_Management')) {
            HC_Agent_Team_Management::capture_deleted_user_snapshot($agent_id, 0, $user);
        }
        $released = self::force_logout_agent_account(
            $agent_id,
            $actor_id,
            'The assigned support agent account was removed. This ticket has returned to the support queue.'
        );
        if (is_wp_error($released)) return $released;

        require_once ABSPATH . 'wp-admin/includes/user.php';
        if (!wp_delete_user($agent_id)) {
            return new WP_Error(
                'agent_delete_failed',
                'The agent was logged out and work was returned to its queues, but WordPress could not delete the account. Retry after resolving the account deletion error.'
            );
        }

        $presence_deleted = $wpdb->delete($wpdb->prefix . 'hc_ai_support_presence', array('user_id' => $agent_id), array('%d'));
        if ($presence_deleted === false) {
            error_log('[HelpCenter Agent Admin] Deleted agent ' . $agent_id . ' but could not remove its orphaned presence row: ' . $wpdb->last_error);
        }

        $configured = array_values(array_diff(
            array_filter(array_map('absint', preg_split('/[,;\\s]+/', (string) HC_Core::get_setting('hc_ai_support_agent_ids', '')))),
            array($agent_id)
        ));
        HC_Core::update_setting('hc_ai_support_agent_ids', implode(',', $configured));
        if (class_exists('HC_Realtime')) HC_Realtime::publish_staff_event('agent.profile', array('agent_id' => $agent_id));
        return true;
    }

    public static function bulk_delete_agents() {
        if(!self::supervisor()||!check_ajax_referer('hc_nonce','nonce',false)) wp_send_json_error(array('message'=>'Administrator permission required.'),403);
        $raw=wp_unslash($_POST['agent_ids']??array());
        $ids=is_array($raw)?$raw:explode(',',(string)$raw);
        $ids=array_values(array_unique(array_filter(array_map('absint',$ids))));
        if(!$ids) wp_send_json_error(array('message'=>'Select at least one agent.'),400);
        if(count($ids)>100) wp_send_json_error(array('message'=>'Delete up to 100 agents per request.'),400);

        global $wpdb;
        $deleted=0; $deleted_ids=array(); $errors=array();
        require_once ABSPATH.'wp-admin/includes/user.php';
        $actor_id=get_current_user_id(); $actor_is_admin=current_user_can('manage_options');
        foreach($ids as $id) {
            $user=get_userdata($id);
            if(!$user || !(in_array('hc_support_agent',(array)$user->roles,true)||in_array('hc_support_manager',(array)$user->roles,true))) {
                $errors[]='Agent or manager #'.$id.' was not found.';
                continue;
            }
            if($id===$actor_id) {
                $errors[]='You cannot delete the account you are currently using.';
                continue;
            }
            if(!$actor_is_admin && in_array('hc_support_manager',(array)$user->roles,true)) {
                $errors[]='Only a site administrator can delete a support-manager account.';
                continue;
            }
            if (in_array('hc_support_manager', (array)$user->roles, true)) {
                if (!class_exists('HC_Agent_Team_Management')) {
                    $errors[]=$user->user_login.': team-management safety service is unavailable; the manager was not deleted.';
                    continue;
                }
                $manager_delete = HC_Agent_Team_Management::delete_manager_account($id, $actor_id);
                if (is_wp_error($manager_delete)) {
                    $errors[]=$user->user_login.': '.$manager_delete->get_error_message();
                    continue;
                }
                $deleted++;
                $deleted_ids[]=$id;
                continue;
            }
            if (class_exists('HC_Agent_Team_Management')) {
                HC_Agent_Team_Management::capture_deleted_user_snapshot($id, 0, $user);
            }
            $released=self::force_logout_agent_account(
                $id,
                $actor_id,
                'The assigned support agent account was removed. This ticket has returned to the support queue.'
            );
            if (is_wp_error($released)) {
                $errors[]=$user->user_login.': '.$released->get_error_message();
                continue;
            }
            $pre_delete_callback=array(__CLASS__,'handle_pre_delete_user');
            $pre_delete_priority=has_action('delete_user',$pre_delete_callback);
            if ($pre_delete_priority!==false) {
                remove_action('delete_user',$pre_delete_callback,$pre_delete_priority);
            }
            try {
                $result=wp_delete_user($id);
            } finally {
                if ($pre_delete_priority!==false) {
                    add_action('delete_user',$pre_delete_callback,(int)$pre_delete_priority,3);
                }
            }
            if ($result) {
                $deleted++;
                $deleted_ids[]=$id;
                $presence_deleted=$wpdb->delete($wpdb->prefix.'hc_ai_support_presence',array('user_id'=>$id),array('%d'));
                if ($presence_deleted===false) {
                    error_log('[HelpCenter Agent Admin] Deleted agent '.$id.' but could not remove its orphaned presence row: '.$wpdb->last_error);
                }
            } else {
                // Retain force_logged_out=1 and the closed availability interval.
                // The admin can retry deletion without allowing the old account back online.
                $errors[]='Tickets were returned to the queue and the agent was logged out, but WordPress could not delete '.$user->user_login.'.';
            }
        }

        // Keep the configured allow-list accurate: failed deletions remain enabled
        // so an administrator can resolve the error and retry safely.
        if($deleted_ids) {
            $configured=array_values(array_diff(
                array_filter(array_map('absint',preg_split('/[,;\\s]+/',(string)HC_Core::get_setting('hc_ai_support_agent_ids','')))),
                $deleted_ids
            ));
            HC_Core::update_setting('hc_ai_support_agent_ids',implode(',',$configured));
            if (class_exists('HC_Realtime')) HC_Realtime::publish_staff_event('agent.profile');
        }

        if($errors) wp_send_json_error(array(
            'message'=>'Deleted '.$deleted.' agent accounts. '.implode(' | ',array_slice($errors,0,5)),
            'deleted'=>$deleted
        ));
        wp_send_json_success(array('message'=>'Deleted '.$deleted.' agent accounts. HelpCenter and HCK assignments were returned to their queues.','deleted'=>$deleted));
    }

    public static function search_agents() {
        if(!self::supervisor()||!check_ajax_referer('hc_nonce','nonce',false)) wp_send_json_error(array('message'=>'Forbidden'),403);
        $q=sanitize_text_field(wp_unslash($_POST['q']??''));
        $ids=self::eligible_support_agent_ids();
        $args=array('include'=>$ids,'orderby'=>'display_name','order'=>'ASC','number'=>100);
        if($q!=='') { $args['search']='*'.esc_attr($q).'*'; $args['search_columns']=array('user_login','user_email','display_name'); }
        $users=$ids?get_users($args):array();
        $out=array();
        foreach($users as $u) $out[]=array('id'=>$u->ID,'name'=>$u->display_name,'email'=>$u->user_email,'login'=>$u->user_login);
        wp_send_json_success(array('agents'=>$out));
    }
    private static function agent_guard() { self::guard(); if(!self::agent())wp_send_json_error(array('message'=>'Only agent accounts may use this endpoint.'),403); }
    /**
     * Queue-excluded agents retain read/download access but cannot mutate
     * records or accept new work in the affected product.
     */
    private static function assert_queue_write_access($product) {
        if (self::workspace_note_supervisor()) return;
        $uid = get_current_user_id();
        $product = sanitize_key($product);
        if (!in_array($product, array('helpcenter','hck'), true)) {
            wp_send_json_error(array('message'=>'Invalid support product.'),400);
        }
        if (!class_exists('HC_Agent_Team_Management')
            || !method_exists('HC_Agent_Team_Management','is_queue_excluded')
            || HC_Agent_Team_Management::is_queue_excluded($uid, $product)) {
            $label = $product === 'hck' ? 'HCK Ticket' : 'HelpCenter';
            wp_send_json_error(array(
                'message'=>'Your '.$label.' queue access is read-only because your manager removed you from new work. You can still view and download existing records, but cannot reply, send messages, add notes, claim, edit, upload or receive assignments. Ask your manager to restore queue access.',
                'code'=>'agent_queue_read_only',
            ),403);
        }
    }
    public static function list_live_conversations() {
        self::agent_guard(); global $wpdb; $uid=get_current_user_id();
        $t=$wpdb->prefix.'hc_ai_escalations'; $m=$wpdb->prefix.'hc_ai_escalation_messages';
        $q=sanitize_text_field(wp_unslash($_POST['q']??''));
        $sql="SELECT t.*, (SELECT content FROM {$m} mm WHERE mm.ticket_id=t.id AND mm.sender_type<>'internal_note' ORDER BY mm.id DESC LIMIT 1) preview, (SELECT COUNT(*) FROM {$m} mc WHERE mc.ticket_id=t.id AND mc.sender_type<>'internal_note') message_count FROM {$t} t WHERE t.assigned_agent_id=%d AND t.status IN ('queued','active','waiting_agent','waiting_customer')";
        $args=array($uid);
        if($q!==''){$like='%'.$wpdb->esc_like($q).'%';$sql.=" AND (CAST(t.id AS CHAR) LIKE %s OR CAST(t.user_id AS CHAR) LIKE %s OR t.visitor_name LIKE %s OR t.visitor_email LIKE %s OR t.issue LIKE %s OR EXISTS (SELECT 1 FROM {$wpdb->users} su WHERE su.ID=t.user_id AND su.user_login LIKE %s) OR EXISTS (SELECT 1 FROM {$m} sm WHERE sm.ticket_id=t.id AND sm.content LIKE %s))";array_push($args,$like,$like,$like,$like,$like,$like,$like);}
        $sql.=' ORDER BY t.last_activity DESC LIMIT 100'; $rows=$wpdb->get_results($wpdb->prepare($sql,$args)); $out=array();
        foreach((array)$rows as $r){if(trim((string)$r->ai_title)===''&&!get_transient('hc_ticket_title_retry_'.(int)$r->id)&&!wp_next_scheduled('hc_agent_generate_ticket_title',array((int)$r->id)))wp_schedule_single_event(time()+3,'hc_agent_generate_ticket_title',array((int)$r->id));$out[]=array('id'=>(int)$r->id,'title'=>(string)$r->ai_title,'visitor_name'=>self::visitor_label($r->visitor_name,$r->visitor_email),'visitor_email'=>$r->visitor_email,'status'=>$r->status,'preview'=>wp_strip_all_tags($r->preview?:$r->issue),'issue'=>$r->issue,'created_at'=>$r->created_at,'last_activity'=>$r->last_activity,'message_count'=>(int)$r->message_count,'priority'=>(string)$r->priority,'assigned_agent_id'=>(int)$r->assigned_agent_id,'assigned_agent_name'=>(string)$r->assigned_agent_name,'agent_connected'=>!empty($r->agent_connected_at));}
        wp_send_json_success(array('tickets'=>$out,'count'=>count($out)));
    }
    private static function customer_history($user_id, $email, $current_hc_id = 0) {
        global $wpdb;
        $user_id=absint($user_id); $email=sanitize_email($email); $out=array('tickets'=>array(),'conversations'=>array(),'ticket_count'=>0,'conversation_count'=>0);
        $ht=$wpdb->prefix.'hck_tickets';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$ht))===$ht) {
            $where=$user_id ? $wpdb->prepare('(user_id=%d OR customer_id=%d OR customer_email=%s)',$user_id,$user_id,$email) : (is_email($email)?$wpdb->prepare('customer_email=%s',$email):'1=0');
            $rows=$wpdb->get_results("SELECT id,ticket_number,subject,status,category,source,created_at,updated_at,agent_id,assigned_to,customer_email FROM {$ht} WHERE {$where} ORDER BY created_at DESC,id DESC LIMIT 500");
            $seen_ticket_ids=array(); foreach((array)$rows as $r){$rid=(int)$r->id;if(!$rid||isset($seen_ticket_ids[$rid]))continue;$seen_ticket_ids[$rid]=true;$history_agent_id=function_exists('hck_get_ticket_agent_id')?hck_get_ticket_agent_id($r):(int)($r->agent_id??$r->assigned_to??0);$a=$history_agent_id?get_userdata((int)$history_agent_id):false;$subject=trim((string)$r->subject);if(substr_count(strtolower($subject),'https://')+substr_count(strtolower($subject),'http://')>1)$subject='HelpCenter follow-up';$out['tickets'][]=array('id'=>$rid,'number'=>function_exists('hck_get_ticket_number')?hck_get_ticket_number($r):(string)$r->ticket_number,'subject'=>$subject,'status'=>(string)$r->status,'source'=>(string)$r->source,'category'=>(string)$r->category,'created_at'=>(string)$r->created_at,'updated_at'=>(string)$r->updated_at,'agent'=>$a?($a->display_name?:$a->user_login):'Unassigned','unread'=>false,'url'=>function_exists('hck_admin_url')?hck_admin_url('view/'.$rid.'/'):'');}
            $out['ticket_count']=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$ht} WHERE {$where}");
        }
        $ct=$wpdb->prefix.'hc_ai_escalations';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$ct))===$ct) {
            $where=$user_id?$wpdb->prepare('(user_id=%d OR visitor_email=%s)',$user_id,$email):(is_email($email)?$wpdb->prepare('visitor_email=%s',$email):'1=0');
            $conversation_where="({$where}) AND status<>'converted'";
            $rows=$wpdb->get_results("SELECT id,issue,ai_title,status,created_at,last_activity,assigned_agent_name,visitor_name FROM {$ct} WHERE {$conversation_where} ORDER BY created_at DESC,id DESC LIMIT 500");
            $seen_conversation_ids=array(); foreach((array)$rows as $r){$rid=(int)$r->id;if(!$rid||isset($seen_conversation_ids[$rid]))continue;$seen_conversation_ids[$rid]=true;$out['conversations'][]=array('id'=>$rid,'title'=>(string)$r->ai_title,'subject'=>(string)$r->ai_title,'status'=>(string)$r->status,'updated_at'=>(string)$r->last_activity,'created_at'=>(string)$r->created_at,'agent'=>(string)$r->assigned_agent_name,'current'=>$rid===(int)$current_hc_id);}
            $out['conversation_count']=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$ct} WHERE {$conversation_where}");
        }
        return $out;
    }

    public static function live_ticket_detail() {
        self::agent_guard(); global $wpdb; $id=absint($_POST['conversation_id']??0); $uid=get_current_user_id();
        $after_id=absint($_POST['after_id']??0); $ai_after_id=absint($_POST['ai_after_id']??0); $after_sequence=absint($_POST['after_sequence']??0); $ai_after_sequence=absint($_POST['ai_after_sequence']??0);
        $table=$wpdb->prefix.'hc_ai_escalations'; $messages=$wpdb->prefix.'hc_ai_escalation_messages';
        $ticket=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d AND assigned_agent_id=%d",$id,$uid));
        if(!$ticket || !in_array($ticket->status,array('queued','active','waiting_agent','waiting_customer'),true)) wp_send_json_error(array('message'=>'This live conversation is no longer assigned to you or has already been converted.'),404);
        $now=current_time('mysql');
        $connected = $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET last_agent_seen_at=%s,agent_connected_at=%s WHERE id=%d AND assigned_agent_id=%d AND status IN ('queued','active','waiting_agent','waiting_customer')",
            $now,$now,$id,$uid
        ));
        if ($connected === false) {
            wp_send_json_error(array('message'=>'Could not register your connection to this conversation. Please refresh and try again.'),500);
        }
        if ($connected === 0) {
            $fresh_connection = $wpdb->get_row($wpdb->prepare("SELECT status,agent_connected_at FROM {$table} WHERE id=%d AND assigned_agent_id=%d",$id,$uid));
            if (!$fresh_connection || !in_array($fresh_connection->status,array('queued','active','waiting_agent','waiting_customer'),true)) {
                wp_send_json_error(array('message'=>'This conversation has already been converted or is no longer available.'),409);
            }
            // A second request in the same second may update no values; accept it
            // only when the first request already recorded the connection.
            if (empty($fresh_connection->agent_connected_at)) {
                wp_send_json_error(array('message'=>'Could not register your connection to this conversation. Please refresh and try again.'),500);
            }
        }
        // Incremental delivery follows the committed per-ticket sequence, not
        // AUTO_INCREMENT allocation order. Permanent IDs remain DOM identities.
        if(isset($_POST['after_sequence']) && $after_sequence > 0){
            $rows=$wpdb->get_results($wpdb->prepare("SELECT id,ticket_sequence,client_message_id,sender_type,sender_name,content,created_at,attachment_path,attachment_name,attachment_mime,attachment_size,attachment_kind,attachment_deleted_at FROM {$messages} WHERE ticket_id=%d AND sender_type<>'internal_note' AND ticket_sequence>%d ORDER BY ticket_sequence ASC LIMIT 450",$id,$after_sequence),ARRAY_A);
        }elseif($after_id===0 && $after_sequence===0){
            $rows=$wpdb->get_results($wpdb->prepare("SELECT id,ticket_sequence,client_message_id,sender_type,sender_name,content,created_at,attachment_path,attachment_name,attachment_mime,attachment_size,attachment_kind,attachment_deleted_at FROM {$messages} WHERE ticket_id=%d AND sender_type<>'internal_note' ORDER BY ticket_sequence DESC LIMIT 450",$id),ARRAY_A);
            $rows=array_reverse((array)$rows);
        }else{
            $query_after_id=max(0,$after_id-250);
            $rows=$wpdb->get_results($wpdb->prepare("SELECT id,ticket_sequence,client_message_id,sender_type,sender_name,content,created_at,attachment_path,attachment_name,attachment_mime,attachment_size,attachment_kind,attachment_deleted_at FROM {$messages} WHERE ticket_id=%d AND sender_type<>'internal_note' AND id>%d ORDER BY id ASC LIMIT 450",$id,$query_after_id),ARRAY_A);
        }
        $out=array(); foreach((array)$rows as $r){$row=array('id'=>(int)$r['id'],'ticket_sequence'=>(int)($r['ticket_sequence']??0),'client_message_id'=>(string)($r['client_message_id']??''),'message_key'=>'ticket:'.(int)$r['id'],'source_type'=>'ticket','sender_type'=>(string)$r['sender_type'],'sender_name'=>(string)$r['sender_name'],'content'=>(string)$r['content'],'created_at'=>(string)$r['created_at'],'attachment_id'=>(int)$r['id'],'attachment_path'=>(string)$r['attachment_path'],'attachment_name'=>(string)$r['attachment_name'],'attachment_mime'=>(string)$r['attachment_mime'],'attachment_size'=>(int)$r['attachment_size'],'attachment_kind'=>(string)$r['attachment_kind'],'attachment_deleted_at'=>(string)$r['attachment_deleted_at']);if(!empty($r['attachment_name'])&&!empty($r['attachment_path'])&&class_exists('HC_Live_Support'))$row['attachment_url']=HC_Live_Support::attachment_preview_url($id,(int)$r['id'],'');$out[]=$row;}
        // The detailed handoff concern is stored in the ticket row as well as the
        // first visitor message. Restore it to the transcript if older records
        // are missing that message row.
        $issue = trim(wp_strip_all_tags((string) $ticket->issue));
        $issue = preg_replace('/(?:\s*Five minutes have passed\\.?\s*Preparing your secure follow-up ticket(?:\\.{1,3}|…)?\s*)+/iu', ' ', $issue);
        $issue = preg_replace('/(?:\s*Five minutes have passed\\.?\s*)+/iu', ' ', (string) $issue);
        $issue = preg_replace('/(?:\s*Preparing your secure follow-up ticket(?:\\.{1,3}|…)?\s*)+/iu', ' ', (string) $issue);
        $issue = trim((string) $issue);
        if ($after_id===0 && mb_strlen($issue) < 100) {
            foreach ($out as $message_row) {
                $candidate_issue = trim(wp_strip_all_tags((string) ($message_row['content'] ?? '')));
                $candidate_issue = preg_replace('/(?:\s*Five minutes have passed\\.?\s*Preparing your secure follow-up ticket(?:\\.{1,3}|…)?\s*)+/iu', ' ', $candidate_issue);
                $candidate_issue = preg_replace('/(?:\s*Five minutes have passed\\.?\s*)+/iu', ' ', (string) $candidate_issue);
                $candidate_issue = preg_replace('/(?:\s*Preparing your secure follow-up ticket(?:\\.{1,3}|…)?\s*)+/iu', ' ', (string) $candidate_issue);
                $candidate_issue = trim((string) $candidate_issue);
                if (($message_row['sender_type'] ?? '') === 'visitor' && mb_strlen($candidate_issue) >= 100) {
                    $issue = $candidate_issue;
                    break;
                }
            }
        }
        $last_ai_id=$ai_after_id;$last_ai_sequence=$ai_after_sequence;
        if (class_exists('HC_Live_Support') && method_exists('HC_Live_Support','get_ticket_ai_history')) {
            $ai_incremental = ($ai_after_sequence > 0 || $ai_after_id > 0);
            foreach ((array)HC_Live_Support::get_ticket_ai_history($ticket,$ai_after_id,200,!$ai_incremental,0,$ai_after_sequence > 0 ? $ai_after_sequence : null) as $ai) {
                $last_ai_id=max($last_ai_id,(int)$ai['id']);$last_ai_sequence=max($last_ai_sequence,(int)($ai['conversation_sequence']??0));
                $ai_id=(int)($ai['id']??0);$out[] = array('id'=>$ai_id,'conversation_sequence'=>(int)($ai['conversation_sequence']??0),'message_key'=>'ai:'.$ai_id,'source_type'=>'ai','sender_type'=>($ai['role']??'')==='user'?'visitor':'ai','sender_name'=>($ai['role']??'')==='user'?(string)$ticket->visitor_name:'AI Assistant','content'=>(string)($ai['content']??''),'created_at'=>(string)($ai['created_at']??''));
            }
        }
        $last_id=$after_id;$last_sequence=$after_sequence; foreach((array)$rows as $row_for_cursor){$last_id=max($last_id,(int)$row_for_cursor['id']);$last_sequence=max($last_sequence,(int)($row_for_cursor['ticket_sequence']??0));}
        $issue_key = preg_replace('/\s+/u', ' ', mb_strtolower($issue));
        $issue_found = false;
        if ($after_id===0 && $issue !== '') {
            foreach ($out as $message_row) {
                if (($message_row['sender_type'] ?? '') === 'visitor' && preg_replace('/\s+/u', ' ', mb_strtolower(trim(wp_strip_all_tags((string) ($message_row['content'] ?? ''))))) === $issue_key) {
                    $issue_found = true;
                    break;
                }
            }
            if (!$issue_found) {
                array_unshift($out, array(
                    'id' => -1 * (int) $ticket->id,
                    'message_key' => 'initial-concern:' . (int) $ticket->id,
                    'source_type' => 'initial_concern',
                    'is_initial_concern' => true,
                    'sender_type' => 'visitor',
                    'sender_name' => (string) ($ticket->visitor_name ?: 'Customer'),
                    'content' => $issue,
                    'created_at' => (string) $ticket->created_at,
                    'attachment_id' => 0,
                    'attachment_path' => '',
                    'attachment_name' => '',
                    'attachment_mime' => '',
                    'attachment_size' => 0,
                    'attachment_kind' => '',
                    'attachment_deleted_at' => ''
                ));
            }
        }
        usort($out,function($a,$b){
            $rank=function($message){$type=(string)($message['source_type']??'');$key=(string)($message['message_key']??'');if($type==='ai'||strpos($key,'ai:')===0)return 0;if(!empty($message['is_initial_concern'])||$type==='initial_concern'||strpos($key,'initial-concern:')===0||strpos($key,'hcissue:')===0)return 1;return 2;};
            $ar=$rank($a);$br=$rank($b);
            $as=$ar===0?(int)($a['conversation_sequence']??0):(int)($a['ticket_sequence']??0);
            $bs=$br===0?(int)($b['conversation_sequence']??0):(int)($b['ticket_sequence']??0);
            // Sequence numbers are allocated while holding the owning
            // conversation row lock, so they express committed order. Timestamps
            // are only a cross-stream/legacy fallback, never the primary order
            // within the same stream.
            if($ar===$br&&$as>0&&$bs>0&&$as!==$bs)return $as<=>$bs;
            $at=(string)($a['created_at']??'');$bt=(string)($b['created_at']??'');
            if($at!==$bt)return strcmp($at,$bt);
            if($ar!==$br)return $ar<=>$br;
            if($as!==$bs&&($as>0||$bs>0))return ($as>0&&$bs>0)?($as<=>$bs):($as>0?-1:1);
            $aid=(int)($a['source_id']??$a['id']??0);$bid=(int)($b['source_id']??$b['id']??0);
            if($aid!==$bid)return $aid<=>$bid;
            return strcmp((string)($a['message_key']??''),(string)($b['message_key']??''));
        });
        wp_send_json_success(array('ticket'=>array('id'=>(int)$ticket->id,'title'=>(string)$ticket->ai_title,'visitor_name'=>self::visitor_label($ticket->visitor_name,$ticket->visitor_email),'visitor_email'=>(string)$ticket->visitor_email,'issue'=>$issue,'status'=>(string)$ticket->status,'priority'=>(string)$ticket->priority,'assigned_agent_id'=>(int)$ticket->assigned_agent_id,'assigned_agent_name'=>(string)$ticket->assigned_agent_name,'created_at'=>(string)$ticket->created_at,'agent_connected'=>true),'messages'=>$out,'last_id'=>$last_id,'last_ai_id'=>$last_ai_id,'last_sequence'=>$last_sequence,'last_ai_sequence'=>$last_ai_sequence,'customer_history'=>(($rows||$last_ai_id>$ai_after_id)?self::customer_history((int)$ticket->user_id,(string)$ticket->visitor_email,(int)$ticket->id):null)));
    }

    public static function convert_live_conversation() {
        self::agent_guard();
        self::assert_queue_write_access('helpcenter');
        if(!class_exists('HCK_HelpCenter_Integration')) wp_send_json_error(array('message'=>'The HCK Ticket System integration is not available.'),503);
        $id=absint($_POST['conversation_id']??0); if(!$id)wp_send_json_error(array('message'=>'Invalid live conversation.'),400);
        $result=HCK_HelpCenter_Integration::agent_convert($id,get_current_user_id());
        if(is_wp_error($result))wp_send_json_error(array('message'=>$result->get_error_message()),409);
        wp_send_json_success($result);
    }

    public static function list_tickets() {
        self::agent_guard(); global $wpdb; list($t,$m)=self::tables();
        $uid=get_current_user_id(); $tab=sanitize_key($_POST['tab']??'assigned'); $q=sanitize_text_field(wp_unslash($_POST['q']??''));
        if ($tab === 'created') {
            $links = $wpdb->prefix . 'hck_hc_links';
            $hck = $wpdb->prefix . 'hck_tickets';
            $links_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $links)) === $links;
            $hck_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $hck)) === $hck;
            if (!$links_exists || !$hck_exists) {
                wp_send_json_success(array('tickets'=>array(),'count'=>0,'counts'=>array('assigned'=>0,'closed'=>0,'queue'=>0)));
            }
            $sql = "SELECT hkt.*, hl.hc_ticket_id, hl.created_at AS converted_at
                    FROM {$links} hl
                    INNER JOIN {$hck} hkt ON hkt.id=hl.hck_ticket_id
                    WHERE hl.converted_by=%d";
            $args = array($uid);
            if ($q !== '') {
                $like = '%' . $wpdb->esc_like($q) . '%';
                $sql .= " AND (CAST(hkt.id AS CHAR) LIKE %s OR hkt.ticket_number LIKE %s OR hkt.subject LIKE %s OR EXISTS (SELECT 1 FROM {$wpdb->users} hcku WHERE hcku.ID=hkt.user_id AND (hcku.user_email LIKE %s OR hcku.user_login LIKE %s)))";
                array_push($args, $like, $like, $like, $like, $like);
            }
            $sql .= " ORDER BY hl.created_at DESC, hkt.id DESC LIMIT 250";
            $rows = $wpdb->get_results($wpdb->prepare($sql, $args));
            $out = array();
            foreach ((array) $rows as $row) {
                $ticket_id = (int) $row->id;
                $customer_id = function_exists('hck_get_ticket_user_id') ? (int) hck_get_ticket_user_id($row) : (int) ($row->user_id ?? ($row->customer_id ?? 0));
                $customer_user = $customer_id ? get_userdata($customer_id) : false;
                $customer_name = function_exists('hck_get_user_display') && $customer_id
                    ? hck_get_user_display($customer_id)
                    : ($customer_user ? ($customer_user->display_name ?: $customer_user->user_login) : 'Customer');
                $ticket_number = function_exists('hck_get_ticket_number')
                    ? hck_get_ticket_number($row)
                    : (string) ($row->ticket_number ?? ('#' . $ticket_id));
                $ticket_url = function_exists('hck_admin_url')
                    ? hck_admin_url('view/' . $ticket_id . '/')
                    : home_url('/ticket/admin/view/' . $ticket_id . '/');
                $out[] = array(
                    'id' => $ticket_id,
                    'title' => (string) ($row->subject ?? $ticket_number),
                    'visitor_name' => $customer_name ?: 'Customer',
                    'status' => (string) ($row->status ?? 'open'),
                    'preview' => 'HCK follow-up from HelpCenter conversation #' . (int) $row->hc_ticket_id,
                    'issue' => (string) ($row->subject ?? ''),
                    'created_at' => (string) ($row->created_at ?? $row->converted_at ?? ''),
                    'last_activity' => (string) ($row->updated_at ?? $row->created_at ?? $row->converted_at ?? ''),
                    'message_count' => 0,
                    'priority' => (string) ($row->priority ?? 'normal'),
                    'assigned_agent_name' => (string) ($row->agent_name ?? ''),
                    'ticket_number' => (string) $ticket_number,
                    'is_hck' => true,
                    'open_url' => $ticket_url,
                );
            }
            wp_send_json_success(array(
                'tickets' => $out,
                'count' => count($out),
                'counts' => array('assigned'=>0,'closed'=>0,'queue'=>0,'created'=>count($out),'unread'=>0,'sla_risk'=>0)
            ));
        }
        if($tab==='closed'){$where="t.status='closed' AND t.closed_by_agent_id=%d";$args=array($uid);}
        elseif($tab==='queue'){$where="t.status IN ('queued','active','waiting_agent','waiting_customer','pending_email') AND t.assigned_agent_id=0";$args=array();}
        elseif($tab==='all'){
            if(!self::workspace_note_supervisor()) wp_send_json_error(array('message'=>'All-ticket browsing is restricted to supervisors.'),403);
            $where="1=1";$args=array();
        }
        else{$where="t.assigned_agent_id=%d AND t.status NOT IN ('closed','archived','converted')";$args=array($uid);}
        // Search narrows the caller's authorized queue; it must never replace the
        // assignment/closed-by predicate with an unrestricted WHERE clause.
        $hck_links=$wpdb->prefix.'hck_hc_links'; $hck_table=$wpdb->prefix.'hck_tickets';
        $has_hck=($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$hck_links))===$hck_links && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$hck_table))===$hck_table);
        $hck_join=$has_hck?" LEFT JOIN {$hck_links} hl ON hl.hc_ticket_id=t.id LEFT JOIN {$hck_table} hkt ON hkt.id=hl.hck_ticket_id ":'';
        $hck_select=$has_hck?"hkt.sla_first_response_due_at,hkt.sla_resolution_due_at,hkt.sla_first_responded_at,hkt.sla_first_response_breached,hkt.sla_resolution_breached,hkt.ticket_number AS hck_ticket_number,":'';
        $ai_messages=$wpdb->prefix.'hc_ai_messages'; $has_ai=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$ai_messages))===$ai_messages;
        $ai_unread=$has_ai?"(SELECT MAX(am.created_at) FROM {$ai_messages} am WHERE am.conversation_id=t.conversation_id AND am.role='user')":"NULL";
        $sql="SELECT t.*, {$hck_select}(SELECT content FROM {$m} mm WHERE mm.ticket_id=t.id AND mm.sender_type IN ('visitor','agent','ai','system') ORDER BY mm.id DESC LIMIT 1) preview, (SELECT sender_type FROM {$m} ms WHERE ms.ticket_id=t.id AND ms.sender_type IN ('visitor','agent','ai','system') ORDER BY ms.id DESC LIMIT 1) preview_sender, (SELECT COUNT(*) FROM {$m} mc WHERE mc.ticket_id=t.id) message_count, (SELECT COUNT(*) FROM {$m} mu WHERE mu.ticket_id=t.id AND mu.sender_type='visitor' AND mu.read_by_agent_at IS NULL) unread_human_count, {$ai_unread} AS last_ai_customer_message_at, GREATEST(COALESCE((SELECT MAX(um.created_at) FROM {$m} um WHERE um.ticket_id=t.id AND um.sender_type='visitor'),'1970-01-01 00:00:00'),COALESCE({$ai_unread},'1970-01-01 00:00:00')) AS last_customer_message_at FROM {$t} t {$hck_join} WHERE {$where}";
        if($q!==''){$like='%'.$wpdb->esc_like($q).'%';$sql.=" AND (CAST(t.id AS CHAR) LIKE %s OR CAST(t.user_id AS CHAR) LIKE %s OR t.visitor_name LIKE %s OR t.visitor_email LIKE %s OR t.issue LIKE %s OR EXISTS (SELECT 1 FROM {$wpdb->users} su WHERE su.ID=t.user_id AND su.user_login LIKE %s) OR EXISTS (SELECT 1 FROM {$m} sm WHERE sm.ticket_id=t.id AND sm.content LIKE %s))";array_push($args,$like,$like,$like,$like,$like,$like,$like);}
        if($tab==='queue'){$sql.=" ORDER BY CASE t.priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END ASC,t.created_at ASC,t.id ASC LIMIT 250";}else{$sql.=' ORDER BY t.last_activity DESC LIMIT 250';}
        $rows=$args?$wpdb->get_results($wpdb->prepare($sql,$args)):$wpdb->get_results($sql);$out=array();$now_ts=time();
        foreach((array)$rows as $r){if(trim((string)$r->ai_title)===''&&!get_transient('hc_ticket_title_retry_'.(int)$r->id)&&!wp_next_scheduled('hc_agent_generate_ticket_title',array((int)$r->id)))wp_schedule_single_event(time()+3,'hc_agent_generate_ticket_title',array((int)$r->id));$due=!empty($r->sla_first_responded_at)?(string)($r->sla_resolution_due_at??''):(string)(($r->sla_first_response_due_at??'')?:($r->sla_resolution_due_at??''));$due_ts=$due?self::site_datetime_timestamp($due):null;$unread=((int)($r->unread_human_count??0)>0)||(!empty($r->last_ai_customer_message_at)&&strtotime($r->last_ai_customer_message_at)>strtotime((string)($r->last_agent_seen_at?:'1970-01-01 00:00:00')));$out[]=array('id'=>(int)$r->id,'title'=>(string)$r->ai_title,'visitor_name'=>self::visitor_label($r->visitor_name,$r->visitor_email),'status'=>$r->status,'preview'=>trim((($r->preview_sender==='visitor')?'Customer: ': (($r->preview_sender==='agent')?'Agent: ':'' )).wp_strip_all_tags($r->preview?:$r->issue)),'issue'=>$r->issue,'last_activity'=>$r->last_activity,'last_customer_message_at'=>(string)$r->last_customer_message_at,'created_at'=>$r->created_at,'message_count'=>(int)$r->message_count,'priority'=>(string)$r->priority,'assigned_agent_id'=>(int)$r->assigned_agent_id,'assigned_agent_name'=>(string)$r->assigned_agent_name,'view_only'=>(int)$r->assigned_agent_id!==$uid || in_array($r->status,array('closed','archived','converted'),true),'unread'=>$unread,'sla'=>array('due_at'=>$due,'remaining_seconds'=>(int)($due_ts!==null?($due_ts-$now_ts):0),'overdue'=>(bool)($due_ts!==null && $due_ts<$now_ts && !in_array($r->status,array('closed','archived','converted'),true)),'due_soon'=>(bool)($due_ts!==null && $due_ts>=$now_ts && $due_ts<=$now_ts+HOUR_IN_SECONDS),'completed'=>(bool)in_array($r->status,array('closed','archived','converted'),true),'ticket_number'=>(string)($r->hck_ticket_number??'')));}
        $assigned_count=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t} WHERE assigned_agent_id=%d AND status NOT IN ('closed','archived','converted')",$uid));
        $queue_count=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$t} WHERE status IN ('queued','active','waiting_agent','waiting_customer','pending_email') AND assigned_agent_id=0");
        $closed_count=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t} WHERE status='closed' AND closed_by_agent_id=%d",$uid));
        // Dashboard counters must cover the complete assigned queue, not only the
        // 250 rows returned for the visible list. Keep the list limit independent.
        $unread_message_time = "(SELECT MAX(um.created_at) FROM {$m} um WHERE um.ticket_id=t.id AND um.sender_type='visitor')";
        if ($has_ai) {
            $unread_message_time = "GREATEST(COALESCE({$unread_message_time},'1970-01-01 00:00:00'),COALESCE((SELECT MAX(am.created_at) FROM {$ai_messages} am WHERE am.conversation_id=t.conversation_id AND am.role='user'),'1970-01-01 00:00:00'))";
        } else {
            $unread_message_time = "COALESCE({$unread_message_time},'1970-01-01 00:00:00')";
        }
        $unread_human_exists="EXISTS (SELECT 1 FROM {$m} um WHERE um.ticket_id=t.id AND um.sender_type='visitor' AND um.read_by_agent_at IS NULL)";
        $unread_ai_exists=$has_ai?"COALESCE((SELECT MAX(am.created_at) FROM {$ai_messages} am WHERE am.conversation_id=t.conversation_id AND am.role='user'),'1970-01-01 00:00:00')>COALESCE(t.last_agent_seen_at,'1970-01-01 00:00:00')":'0=1';
        $unread_count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$t} t WHERE t.assigned_agent_id=%d AND t.status NOT IN ('closed','archived','converted') AND ({$unread_human_exists} OR {$unread_ai_exists})",
            $uid
        ));
        $sla_risk_count = 0;
        if ($has_hck) {
            $sla_due_expr = "CASE WHEN hkt.sla_first_responded_at IS NOT NULL THEN hkt.sla_resolution_due_at ELSE COALESCE(hkt.sla_first_response_due_at,hkt.sla_resolution_due_at) END";
            $sla_risk_count = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$t} t WHERE t.assigned_agent_id=%d AND t.status NOT IN ('closed','archived','converted') AND EXISTS (SELECT 1 FROM {$hck_links} hl INNER JOIN {$hck_table} hkt ON hkt.id=hl.hck_ticket_id WHERE hl.hc_ticket_id=t.id AND {$sla_due_expr} IS NOT NULL AND {$sla_due_expr}<=%s)",
                $uid,
                current_datetime()->modify('+1 hour')->format('Y-m-d H:i:s')
            ));
        }
        // Each product exposes its own actionable count and admission limit.
        // Shared agent identity/presence does not mean a ticket consumes a
        // HelpCenter conversation slot or vice versa.
        $helpcenter_active_count = function_exists('hck_get_agent_helpcenter_workload_count')
            ? (int) hck_get_agent_helpcenter_workload_count($uid)
            : max(0, $assigned_count);
        $hck_active_count = function_exists('hck_get_agent_ticket_workload_count')
            ? (int) hck_get_agent_ticket_workload_count($uid)
            : null;
        if ($helpcenter_active_count >= PHP_INT_MAX) $helpcenter_active_count = -1;
        if ($hck_active_count !== null && $hck_active_count >= PHP_INT_MAX) $hck_active_count = -1;
        $helpcenter_capacity = function_exists('hck_get_agent_helpcenter_capacity')
            ? max(1, (int) hck_get_agent_helpcenter_capacity($uid))
            : max(1, absint(HC_Core::get_setting('hc_ai_support_default_workload_capacity','1')) ?: 1);
        $hck_capacity = function_exists('hck_get_agent_ticket_capacity')
            ? max(1, (int) hck_get_agent_ticket_capacity($uid))
            : 15;
        $availability_totals = self::availability_totals($uid);
        wp_send_json_success(array('tickets'=>$out,'count'=>count($out),'counts'=>array(
            'assigned'=>$assigned_count,
            'closed'=>$closed_count,
            'queue'=>$queue_count,
            'unread'=>$unread_count,
            'sla_risk'=>$sla_risk_count,
            'helpcenter_active'=>$helpcenter_active_count,
            'helpcenter_capacity'=>$helpcenter_capacity,
            'hck_active'=>$hck_active_count,
            'hck_capacity'=>$hck_capacity,
            'available_seconds_today'=>max(0, (int) ($availability_totals['available_seconds_today'] ?? 0))
        )));
    }
    /**
     * Unified, type-aware search across HelpCenter conversations and HCK tickets.
     * Numeric identifiers never search message bodies or timestamps. HCK and
     * HelpCenter remain separate stores; hck_hc_links is the authoritative
     * relationship for a HelpCenter conversation converted into an HCK ticket.
     */
    public static function global_search() {
        self::agent_guard();
        global $wpdb;

        $raw = trim(sanitize_text_field(wp_unslash($_POST['q'] ?? '')));
        if ($raw === '') wp_send_json_error(array('message' => 'Enter something to search.'), 400);
        if (mb_strlen($raw) > 120) $raw = mb_substr($raw, 0, 120);

        $query = trim($raw);
        $numeric_id = 0;
        if (preg_match('/^#([0-9]{1,18})$/', $query, $match) || preg_match('/^([0-9]{1,6})$/', $query, $match)) {
            $numeric_id = (int) $match[1];
            $query_type = 'ticket_id';
        } elseif (preg_match('/^[0-9]{7,18}$/', $query)) {
            // Long bare numeric values are treated as phone numbers. Prefix
            // with # when an agent intends an unusually long numeric ticket ID.
            $query_type = 'phone';
        } elseif (is_email($query)) {
            $query_type = 'email';
        } elseif (preg_match('/^[A-Za-z]{1,12}[-_][A-Za-z0-9_-]{2,60}$/', $query)) {
            $query_type = 'ticket_number';
        } elseif (preg_match('/^[0-9+() .-]{7,24}$/', $query) && preg_match('/[0-9]{7,}/', preg_replace('/\D+/', '', $query))) {
            $query_type = 'phone';
        } else {
            $query_type = 'text';
        }

        // Numeric IDs are exact-only. Short numeric strings must never match
        // message content, dates, phone fragments, or unrelated timestamps.
        $like = '%' . $wpdb->esc_like($query) . '%';
        $phone_digits = preg_replace('/\D+/', '', $query);
        $uid = get_current_user_id();
        $supervisor = self::workspace_note_supervisor();
        list($hc_tickets, $hc_messages) = self::tables();
        $results = array();
        $seen = array();
        $counts = array('conversations' => 0, 'hck' => 0, 'followups' => 0);

        $can_view_hc = static function($row) use ($uid, $supervisor) {
            return $supervisor || (int) $row->assigned_agent_id === (int) $uid || ((string) $row->status === 'closed' && (int) $row->closed_by_agent_id === (int) $uid);
        };
        $add_hc = function($row, $relationship = '') use (&$results, &$seen, &$counts, $can_view_hc, $hc_messages) {
            if (!$row || !$can_view_hc($row)) return;
            $id = (int) $row->id;
            $key = 'hc:' . $id;
            if (isset($seen[$key])) return;
            $seen[$key] = true;
            global $wpdb;
            $preview = $wpdb->get_var($wpdb->prepare(
                "SELECT content FROM {$hc_messages} WHERE ticket_id=%d AND sender_type<>'internal_note' ORDER BY id DESC LIMIT 1", $id
            ));
            if ($preview === null || $preview === '') $preview = (string) $row->issue;
            $preview = trim(wp_strip_all_tags((string) $preview));
            if (mb_strlen($preview) > 220) $preview = mb_substr($preview, 0, 220) . '…';
            $title = trim((string) $row->ai_title) ?: 'HelpCenter conversation #' . $id;
            $results[] = array(
                'kind' => 'conversation', 'id' => $id, 'title' => $title,
                'number' => 'HC #' . $id,
                'customer' => self::visitor_label($row->visitor_name, $row->visitor_email),
                'email' => (string) $row->visitor_email, 'status' => (string) $row->status,
                'updated_at' => (string) ($row->last_activity ?: $row->created_at),
                'preview' => $preview, 'relationship' => $relationship,
                'url' => add_query_arg(array('tab' => 'all', 'ticket' => $id), home_url('/support-agent/')),
            );
            $counts['conversations']++;
        };

        $hck_table = $wpdb->prefix . 'hck_tickets';
        $hck_messages = $wpdb->prefix . 'hck_ticket_messages';
        $links_table = $wpdb->prefix . 'hck_hc_links';
        $has_hck = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $hck_table)) === $hck_table;
        $has_hck_messages = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $hck_messages)) === $hck_messages;
        $has_links = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $links_table)) === $links_table;

        $can_view_hck = static function($ticket) use ($uid) {
            if (!$ticket) return false;
            $is_supervisor = function_exists('hck_is_supervisor_user')
                ? hck_is_supervisor_user($uid)
                : (user_can($uid, 'manage_options') || user_can($uid, 'manage_woocommerce') || user_can($uid, 'hck_view_tickets'));
            if ($is_supervisor) return true;
            return function_exists('hck_get_ticket_agent_id') && hck_get_ticket_agent_id($ticket) === (int) $uid;
        };
        $add_hck = function($row, $relationship = '') use (&$results, &$seen, &$counts, $can_view_hck, $has_hck_messages, $hck_messages, $has_links, $links_table, $wpdb) {
            if (!$row) return;
            $id = (int) $row->id;
            $ticket = function_exists('hck_get_ticket') ? hck_get_ticket($id) : $row;
            if (!$ticket || !$can_view_hck($ticket)) return;
            $key = 'hck:' . $id;
            if (isset($seen[$key])) return;
            $seen[$key] = true;
            $preview = '';
            if ($has_hck_messages) {
                $preview = (string) $wpdb->get_var($wpdb->prepare(
                    "SELECT message FROM {$hck_messages} WHERE ticket_id=%d AND is_internal=0 AND is_deleted=0 ORDER BY id DESC LIMIT 1", $id
                ));
            }
            if ($preview === '') $preview = (string) ($row->subject ?? '');
            $preview = trim(wp_strip_all_tags($preview));
            if (mb_strlen($preview) > 220) $preview = mb_substr($preview, 0, 220) . '…';
            $is_hc_followup = false;
            if ($has_links) {
                $is_hc_followup = (bool) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$links_table} WHERE hck_ticket_id=%d LIMIT 1", $id));
            }
            $kind = $is_hc_followup ? 'followup' : 'hck';
            $results[] = array(
                'kind' => $kind, 'id' => $id, 'title' => (string) ($row->subject ?? ''),
                'number' => !empty($row->ticket_number) ? (string) $row->ticket_number : (function_exists('hck_get_ticket_number') ? hck_get_ticket_number($ticket) : 'HCK #' . $id),
                'customer' => trim((string) ($row->customer_name ?? '')) ?: 'Customer',
                'email' => (string) ($row->customer_email ?? ''), 'status' => (string) ($row->status ?? ''),
                'updated_at' => (string) (($row->updated_at ?? '') ?: ($row->created_at ?? '')),
                'preview' => $preview, 'relationship' => $relationship,
                'url' => function_exists('hck_admin_url') ? hck_admin_url('view/' . $id . '/') : home_url('/ticket/admin/view/' . $id . '/'),
            );
            if ($is_hc_followup) $counts['followups']++; else $counts['hck']++;
        };

        // Search HelpCenter records using only fields appropriate to the query type.
        $hc_where = $supervisor ? '1=1' : "(t.assigned_agent_id=%d OR (t.status='closed' AND t.closed_by_agent_id=%d))";
        $hc_args = $supervisor ? array() : array($uid, $uid);
        if ($query_type === 'ticket_id') {
            $hc_where .= ' AND t.id=%d'; $hc_args[] = $numeric_id;
        } elseif ($query_type === 'email') {
            $hc_where .= ' AND t.visitor_email=%s'; $hc_args[] = strtolower($query);
        } elseif ($query_type === 'ticket_number') {
            // HelpCenter identifiers are numeric; a formatted HCK number is not
            // treated as a HelpCenter message-text search.
            $hc_where .= ' AND 1=0';
        } elseif ($query_type === 'phone') {
            $phone_expr = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(meta_value,' ',''),'-',''),'(',''),')',''),'+',''),'.','')";
            $hc_where .= " AND EXISTS (SELECT 1 FROM {$wpdb->usermeta} ph WHERE ph.user_id=t.user_id AND ph.meta_key IN ('billing_phone','phone','billing_phone_number') AND {$phone_expr}=%s)";
            $hc_args[] = $phone_digits;
        } else {
            if (mb_strlen($query) < 3) wp_send_json_error(array('message' => 'For text search, enter at least 3 characters. Use # followed by a ticket ID for exact lookup.'), 400);
            $hc_where .= " AND (t.ai_title LIKE %s OR t.visitor_name LIKE %s OR t.visitor_email LIKE %s OR t.issue LIKE %s OR EXISTS (SELECT 1 FROM {$hc_messages} sm WHERE sm.ticket_id=t.id AND sm.sender_type<>'internal_note' AND sm.content LIKE %s))";
            array_push($hc_args, $like, $like, $like, $like, $like);
        }
        $hc_sql = "SELECT t.id,t.ai_title,t.visitor_name,t.visitor_email,t.status,t.assigned_agent_id,t.closed_by_agent_id,t.last_activity,t.created_at,t.issue FROM {$hc_tickets} t WHERE {$hc_where} ORDER BY t.last_activity DESC,t.id DESC LIMIT 60";
        $hc_rows = $hc_args ? $wpdb->get_results($wpdb->prepare($hc_sql, $hc_args)) : $wpdb->get_results($hc_sql);
        foreach ((array) $hc_rows as $row) $add_hc($row);

        // Search HCK tickets. A numeric query is exact ID only; message bodies
        // are searched only for meaningful alphabetic/general text queries.
        if ($has_hck) {
            $hck_where = '1=1'; $hck_args = array();
            if ($query_type === 'ticket_id') {
                $hck_where .= ' AND ht.id=%d'; $hck_args[] = $numeric_id;
            } elseif ($query_type === 'ticket_number') {
                $hck_where .= ' AND ht.ticket_number=%s'; $hck_args[] = strtoupper($query);
            } elseif ($query_type === 'email') {
                $hck_where .= ' AND ht.customer_email=%s'; $hck_args[] = strtolower($query);
            } elseif ($query_type === 'phone') {
                $phone_expr = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(meta_value,' ',''),'-',''),'(',''),')',''),'+',''),'.','')";
                $hck_where .= " AND (EXISTS (SELECT 1 FROM {$wpdb->usermeta} ph WHERE ph.user_id=ht.user_id AND ph.meta_key IN ('billing_phone','phone','billing_phone_number') AND {$phone_expr}=%s) OR EXISTS (SELECT 1 FROM {$wpdb->usermeta} ph2 WHERE ph2.user_id=ht.customer_id AND ph2.meta_key IN ('billing_phone','phone','billing_phone_number') AND {$phone_expr}=%s))";
                $hck_args[] = $phone_digits; $hck_args[] = $phone_digits;
            } else {
                if (mb_strlen($query) < 3) wp_send_json_error(array('message' => 'For text search, enter at least 3 characters. Use # followed by a ticket ID for exact lookup.'), 400);
                $message_clause = $has_hck_messages ? " OR EXISTS (SELECT 1 FROM {$hck_messages} hm WHERE hm.ticket_id=ht.id AND hm.is_internal=0 AND hm.is_deleted=0 AND hm.message LIKE %s)" : '';
                $hck_where .= " AND (ht.subject LIKE %s OR COALESCE(ht.customer_name,'') LIKE %s OR COALESCE(ht.customer_email,'') LIKE %s{$message_clause})";
                array_push($hck_args, $like, $like, $like);
                if ($has_hck_messages) $hck_args[] = $like;
            }
            $hck_sql = "SELECT ht.id,ht.ticket_number,ht.subject,ht.status,ht.customer_name,ht.customer_email,ht.created_at,ht.updated_at FROM {$hck_table} ht WHERE {$hck_where} ORDER BY ht.updated_at DESC,ht.id DESC LIMIT 60";
            $hck_rows = $hck_args ? $wpdb->get_results($wpdb->prepare($hck_sql, $hck_args)) : $wpdb->get_results($hck_sql);
            foreach ((array) $hck_rows as $row) $add_hck($row);

            // Expand real HelpCenter <-> HCK conversion relationships in both
            // directions. Do not infer links from customer names or email alone.
            if ($has_links) {
                $matched_hck_ids = array();
                foreach ($results as $result) if (in_array($result['kind'], array('hck', 'followup'), true)) $matched_hck_ids[] = (int) $result['id'];
                foreach (array_unique($matched_hck_ids) as $hck_id) {
                    $link = $wpdb->get_row($wpdb->prepare("SELECT hc_ticket_id FROM {$links_table} WHERE hck_ticket_id=%d LIMIT 1", $hck_id));
                    if ($link) {
                        $hc_row = $wpdb->get_row($wpdb->prepare("SELECT t.id,t.ai_title,t.visitor_name,t.visitor_email,t.status,t.assigned_agent_id,t.closed_by_agent_id,t.last_activity,t.created_at,t.issue FROM {$hc_tickets} t WHERE t.id=%d", (int) $link->hc_ticket_id));
                        if ($hc_row) $add_hc($hc_row, 'Original HelpCenter conversation converted to this HCK follow-up');
                    }
                }
                $matched_hc_ids = array();
                foreach ($results as $result) if ($result['kind'] === 'conversation') $matched_hc_ids[] = (int) $result['id'];
                foreach (array_unique($matched_hc_ids) as $hc_id) {
                    $link = $wpdb->get_row($wpdb->prepare("SELECT hck_ticket_id FROM {$links_table} WHERE hc_ticket_id=%d LIMIT 1", $hc_id));
                    if ($link) {
                        $hck_row = $wpdb->get_row($wpdb->prepare("SELECT id,ticket_number,subject,status,customer_name,customer_email,created_at,updated_at FROM {$hck_table} WHERE id=%d", (int) $link->hck_ticket_id));
                        if ($hck_row) $add_hck($hck_row, 'Follow-up ticket created from this HelpCenter conversation');
                    }
                }
            }
        }

        // Newest activity first. No duplicate rows are possible because the
        // source-system ID is the dedupe key; numeric searches are exact-only.
        usort($results, static function($a, $b) {
            $date = strcmp((string) $b['updated_at'], (string) $a['updated_at']);
            if ($date !== 0) return $date;
            return strcmp((string) $a['number'], (string) $b['number']);
        });
        wp_send_json_success(array(
            'query' => $query, 'query_type' => $query_type,
            'results' => $results, 'counts' => $counts, 'count' => count($results),
        ));
    }

    private static function access_ticket($id,$allow_closed=false) { global $wpdb;list($t)=self::tables();$ticket=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE id=%d",$id));if(!$ticket)wp_send_json_error(array('message'=>'Ticket not found.'),404);if((int)$ticket->assigned_agent_id!==get_current_user_id()&&!($allow_closed&&$ticket->status==='closed'&&(int)$ticket->closed_by_agent_id===get_current_user_id()))wp_send_json_error(array('message'=>'This ticket is not assigned to you. Search does not grant access to an active ticket owned by another agent.'),403);return $ticket; }
    private static function access_ticket_for_note($id) { if (!self::workspace_note_supervisor()) return self::access_ticket($id,true); global $wpdb; list($t)=self::tables(); $ticket=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE id=%d",absint($id))); if(!$ticket) wp_send_json_error(array('message'=>'Ticket not found.'),404); return $ticket; }
    public static function send_followup_email() {
        self::agent_guard();
        self::assert_queue_write_access('helpcenter');
        global $wpdb;
        $id=absint($_POST['ticket_id']??0);
        $subject=sanitize_text_field(wp_unslash($_POST['subject']??''));
        $message=trim(sanitize_textarea_field(wp_unslash($_POST['message']??'')));
        if(!$id || $subject==='' || $message==='') wp_send_json_error(array('message'=>'Enter an email subject and message.'),400);
        if(mb_strlen($subject)>180 || mb_strlen($message)>5000) wp_send_json_error(array('message'=>'The subject or message is too long.'),400);
        $table=$wpdb->prefix.'hc_ai_escalations';
        $ticket=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d",$id));
        if(!$ticket) wp_send_json_error(array('message'=>'The conversation could not be found.'),404);
        if((int)$ticket->assigned_agent_id!==get_current_user_id() && !current_user_can('manage_options')) wp_send_json_error(array('message'=>'Only the assigned agent can email this customer.'),403);
        if(in_array($ticket->status,array('closed','converted'),true)) wp_send_json_error(array('message'=>'This conversation is closed or has been converted. Use the HCK ticket portal for further follow-up.'),409);
        $email=sanitize_email($ticket->visitor_email);
        if(!is_email($email)) wp_send_json_error(array('message'=>'This customer does not have a valid email address.'),400);
        $name=sanitize_text_field($ticket->visitor_name?:'Customer');
        $agent=wp_get_current_user();
        $body='<p>Hello '.esc_html($name).',</p>'.wpautop(esc_html($message)).'<p>Regards,<br>'.esc_html($agent->display_name?:'Support Team').'</p>';
        $html='<!doctype html><html><body style="font-family:Arial,sans-serif;color:#263044;line-height:1.6">'.$body.'<hr><p style="font-size:12px;color:#8992a3">'.esc_html(get_bloginfo('name')).' Support</p></body></html>';
        $headers=array('Content-Type: text/html; charset=UTF-8');
        // Use exactly one mail transport attempt. hck_send_mail() itself wraps
        // wp_mail(); retrying wp_mail after a false result can deliver a duplicate
        // when the transport accepted the message but reported an ambiguous error.
        if(function_exists('hck_send_mail')) $sent=hck_send_mail($email,$subject,$html);
        else $sent=wp_mail($email,$subject,$html,$headers);
        if(!$sent) {
            error_log('[HelpCenter Agent] Follow-up email failed for HC conversation '.$id.' to '.$email.'; check SMTP/wp_mail provider logs.');
            wp_send_json_error(array('message'=>'The mail server did not confirm this email. Check the SMTP connection and provider logs before retrying to avoid sending a duplicate.'),502);
        }
        $log='Follow-up email sent to '.$email.'. Subject: '.$subject."\n\n".$message;
        $note_duplicate=false;
        $audit_message_id=HC_Live_Support::insert_message(
            $id,(int)$ticket->conversation_id,'internal_note',get_current_user_id(),
            $agent->display_name?:'Support',$log,'',$note_duplicate,'not_required',true,true
        );
        if(!$audit_message_id) {
            error_log('[HelpCenter Agent] Follow-up email was accepted for HC conversation '.$id.' but the internal audit note could not be saved: '.$wpdb->last_error);
        }
        wp_send_json_success(array(
            'message'=>$audit_message_id
                ? 'Follow-up email accepted by the mail server and sent to '.$email.'.'
                : 'The email was accepted by the mail server, but its internal audit note could not be saved. Notify an administrator.',
            'audit_saved'=>(bool)$audit_message_id
        ));
    }

    public static function acknowledge_visible_messages() {
        self::agent_guard();global $wpdb;list($t,$m)=self::tables();
        $ticket_id=absint($_POST['ticket_id']??0);$uid=get_current_user_id();
        $ticket=$wpdb->get_row($wpdb->prepare("SELECT id,conversation_id,assigned_agent_id,status,closed_by_agent_id FROM {$t} WHERE id=%d",$ticket_id));
        if(!$ticket)wp_send_json_error(array('message'=>'Ticket not found.'),404);
        $is_supervisor=self::workspace_note_supervisor();$assigned=(int)$ticket->assigned_agent_id===$uid;$own_closed=$ticket->status==='closed'&&(int)$ticket->closed_by_agent_id===$uid;
        if(!$assigned&&!$own_closed&&!$is_supervisor)wp_send_json_error(array('message'=>'You cannot acknowledge messages in this ticket.'),403);
        $raw=wp_unslash($_POST['message_ids']??array());$ids=is_array($raw)?$raw:explode(',',(string)$raw);$ids=array_values(array_unique(array_filter(array_map('absint',$ids))));if(count($ids)>500)$ids=array_slice($ids,0,500);
        $raw_ai=wp_unslash($_POST['ai_message_ids']??array());$ai_ids=is_array($raw_ai)?$raw_ai:explode(',',(string)$raw_ai);$ai_ids=array_values(array_unique(array_filter(array_map('absint',$ai_ids))));if(count($ai_ids)>500)$ai_ids=array_slice($ai_ids,0,500);
        $now=current_time('mysql');$ack=array();$ack_ai=array();$latest='';
        if($ids){$ph=implode(',',array_fill(0,count($ids),'%d'));$rows=$wpdb->get_results($wpdb->prepare("SELECT id,created_at FROM {$m} WHERE ticket_id=%d AND sender_type='visitor' AND id IN ({$ph})",array_merge(array($ticket_id),$ids)));$ack=array_map(static function($row){return (int)$row->id;},(array)$rows);if($ack){$ack_ph=implode(',',array_fill(0,count($ack),'%d'));$wpdb->query($wpdb->prepare("UPDATE {$m} SET read_by_agent_at=%s WHERE ticket_id=%d AND sender_type='visitor' AND id IN ({$ack_ph}) AND read_by_agent_at IS NULL",array_merge(array($now,$ticket_id),$ack)));foreach((array)$rows as $row)if((string)$row->created_at>$latest)$latest=(string)$row->created_at;}}
        $ticket_conversation_id=(int)$ticket->conversation_id;
        if($ai_ids&&$ticket_conversation_id){$ai_table=$wpdb->prefix.'hc_ai_messages';$ai_ph=implode(',',array_fill(0,count($ai_ids),'%d'));$ai_rows=$wpdb->get_results($wpdb->prepare("SELECT id,created_at FROM {$ai_table} WHERE conversation_id=%d AND role='user' AND id IN ({$ai_ph})",array_merge(array($ticket_conversation_id),$ai_ids)));$ack_ai=array_map(static function($row){return (int)$row->id;},(array)$ai_rows);foreach((array)$ai_rows as $row)if((string)$row->created_at>$latest)$latest=(string)$row->created_at;}
        if($latest!=='')$wpdb->query($wpdb->prepare("UPDATE {$t} SET last_agent_seen_at=GREATEST(COALESCE(last_agent_seen_at,'1970-01-01 00:00:00'),%s) WHERE id=%d",$latest,$ticket_id));
        $unread_human=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$m} WHERE ticket_id=%d AND sender_type='visitor' AND read_by_agent_at IS NULL",$ticket_id));
        $ai_latest=$ticket_conversation_id?(string)$wpdb->get_var($wpdb->prepare("SELECT MAX(created_at) FROM {$wpdb->prefix}hc_ai_messages WHERE conversation_id=%d AND role='user'",$ticket_conversation_id)):'';$seen_at=(string)$wpdb->get_var($wpdb->prepare("SELECT last_agent_seen_at FROM {$t} WHERE id=%d",$ticket_id));
        $unread=($unread_human>0)||($ai_latest!==''&&strtotime($ai_latest)>strtotime($seen_at?:'1970-01-01 00:00:00'));
        wp_send_json_success(array('acknowledged'=>$ack,'acknowledged_ai'=>$ack_ai,'unread_remaining'=>$unread?1:0,'last_agent_seen_at'=>$latest));
    }

    public static function ticket_detail() {
        self::agent_guard(); global $wpdb; list($t,$m)=self::tables();
        $id=absint($_POST['ticket_id']??0); $uid=get_current_user_id();
        $ticket=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE id=%d",$id));
        if(!$ticket) wp_send_json_error(array('message'=>'Ticket not found.'),404);
        // Client-supplied search/view_all flags are never authorization. The
        // server independently verifies assignment, own-closed history or supervisor.
        $is_supervisor=self::workspace_note_supervisor();
        $is_assigned=(int)$ticket->assigned_agent_id===$uid;
        $is_own_closed=$ticket->status==='closed' && (int)$ticket->closed_by_agent_id===$uid;
        $can_handle=$is_assigned && !in_array($ticket->status,array('closed','archived','converted'),true);
        $can_assign=($is_assigned || $is_supervisor) && !in_array($ticket->status,array('closed','archived','converted'),true);
        $after=absint($_POST['after_id']??0);$ai_after=absint($_POST['ai_after_id']??0);$after_sequence=absint($_POST['after_sequence']??0);$ai_after_sequence=absint($_POST['ai_after_sequence']??0);
        $before_id=absint($_POST['before_id']??0);$ai_before_id=absint($_POST['ai_before_id']??0);$before_sequence=absint($_POST['before_sequence']??0);$ai_before_sequence=absint($_POST['ai_before_sequence']??0);
        $older_page=($before_id>0||$ai_before_id>0||$before_sequence>0||$ai_before_sequence>0);
        $initial_latest=!$older_page&&!empty($_POST['initial_latest'])&&$after===0&&$ai_after===0&&$after_sequence===0&&$ai_after_sequence===0;
        $has_older_messages=false;$has_older_ai_messages=false;$next_before_id=0;$next_ai_before_id=0;$next_before_sequence=0;$next_ai_before_sequence=0;
        // Opening may connect the agent, but it must not mark every customer
        // message read. Visible-message acknowledgements are handled separately.
        if((int)$ticket->assigned_agent_id===$uid&&$initial_latest&&$can_handle&&in_array((string)$ticket->status,array('queued','active','waiting_agent','waiting_customer'),true)&&empty($ticket->agent_connected_at)){$seen=current_time('mysql');$wpdb->update($t,array('agent_connected_at'=>$seen),array('id'=>$id),array('%s'),array('%d'));$ticket->agent_connected_at=$seen;}
        if(!$is_assigned&&!$is_own_closed&&!$is_supervisor)wp_send_json_error(array('message'=>'This ticket is not assigned to you. Only your assigned tickets and tickets you closed are available in this workspace.'),403);
        $d1_human_rows = null;
        $can_read_d1_messages = !$before_id && !$after && ($initial_latest || $before_sequence > 0 || $after_sequence > 0);
        if (function_exists('hck_cf_live_get_records') && get_option('hck_cf_live_reads_enabled', '0') === '1' && $can_read_d1_messages) {
            $d1_args = array('limit'=>($initial_latest || $older_page) ? 101 : 100);
            if ($before_sequence) $d1_args['before_sort'] = $before_sequence;
            elseif ($after_sequence > 0 && !$initial_latest) $d1_args['after_sort'] = $after_sequence;
            elseif ($initial_latest) $d1_args['latest'] = true;
            $d1_rows = hck_cf_live_get_records('hc_message', (string)$id, $d1_args);
            if (!is_wp_error($d1_rows)) {
                $d1_human_rows = array_map(function($row){ return get_object_vars($row); }, (array)$d1_rows);
                if ($initial_latest || $older_page) {
                    $has_older_messages = count($d1_human_rows) > 100;
                    if ($has_older_messages) array_shift($d1_human_rows);
                }
            }
        }

        if (is_array($d1_human_rows)) {
            $msgs = $d1_human_rows;
        } elseif($older_page){
            $msgs=array();
            if($before_sequence){$human_rows=(array)$wpdb->get_results($wpdb->prepare("SELECT * FROM {$m} WHERE ticket_id=%d AND ticket_sequence<%d ORDER BY ticket_sequence DESC LIMIT 101",$id,$before_sequence),ARRAY_A);$has_older_messages=count($human_rows)>100;if($has_older_messages)array_pop($human_rows);$msgs=array_merge($msgs,array_reverse($human_rows));}
            elseif($before_id){$human_rows=(array)$wpdb->get_results($wpdb->prepare("SELECT * FROM {$m} WHERE ticket_id=%d AND id<%d ORDER BY id DESC LIMIT 101",$id,$before_id),ARRAY_A);$has_older_messages=count($human_rows)>100;if($has_older_messages)array_pop($human_rows);$msgs=array_merge($msgs,array_reverse($human_rows));}
        }elseif(!$initial_latest){
            if(isset($_POST['after_sequence']))$msgs=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$m} WHERE ticket_id=%d AND ticket_sequence>%d ORDER BY ticket_sequence ASC LIMIT 100",$id,$after_sequence),ARRAY_A);
            else $msgs=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$m} WHERE ticket_id=%d AND id>%d ORDER BY id ASC LIMIT 100",$id,$after),ARRAY_A);
        }
        else{$human_rows=(array)$wpdb->get_results($wpdb->prepare("SELECT * FROM {$m} WHERE ticket_id=%d ORDER BY ticket_sequence DESC LIMIT 101",$id),ARRAY_A);$has_older_messages=count($human_rows)>100;if($has_older_messages)array_pop($human_rows);$msgs=array_reverse($human_rows);}
        $last_message_cursor=$after;$last_message_sequence=$after_sequence;foreach((array)$msgs as $delivered_message){$last_message_cursor=max($last_message_cursor,(int)($delivered_message['id']??0));$last_message_sequence=max($last_message_sequence,(int)($delivered_message['ticket_sequence']??0));}
        $ai_last=$ai_after;$ai_last_sequence=$ai_after_sequence;
        if(class_exists('HC_Live_Support')){
            if($older_page&&($ai_before_sequence||$ai_before_id)){$ai_rows=HC_Live_Support::get_ticket_ai_history($ticket,0,101,false,$ai_before_id,null,$ai_before_sequence?:null);$has_older_ai_messages=count($ai_rows)>100;if($has_older_ai_messages)array_shift($ai_rows);}
            else{$ai_rows=HC_Live_Support::get_ticket_ai_history($ticket,$ai_after,$initial_latest?101:1500,$initial_latest,0,(!$initial_latest && isset($_POST['ai_after_sequence']))?$ai_after_sequence:null);if($initial_latest){$has_older_ai_messages=count($ai_rows)>100;if($has_older_ai_messages)array_shift($ai_rows);}}
            foreach((array)$ai_rows as $a){$ai_last=max($ai_last,(int)$a['id']);$ai_last_sequence=max($ai_last_sequence,(int)($a['conversation_sequence']??0));$msgs[]=array('id'=>0,'message_key'=>'ai:'.(int)$a['id'],'source_id'=>(int)$a['id'],'source_type'=>'ai','conversation_sequence'=>(int)($a['conversation_sequence']??0),'ticket_id'=>$id,'sender_type'=>$a['role']==='user'?'visitor':'ai','sender_name'=>$a['role']==='user'?self::visitor_label($ticket->visitor_name,$ticket->visitor_email):'AI Assistant','content'=>$a['content'],'created_at'=>$a['created_at']);}
        }
        usort($msgs,function($a,$b){
            $stream_rank=function($message){
                $key=(string)($message['message_key']??'');
                if(($message['source_type']??'')==='ai'||strpos($key,'ai:')===0)return 0;
                if(!empty($message['is_initial_concern'])||strpos($key,'hcissue:')===0||strpos($key,'initial-concern:')===0)return 1;
                return 2;
            };
            $ar=$stream_rank($a);$br=$stream_rank($b);
            $as=$ar===0?(int)($a['conversation_sequence']??0):(int)($a['ticket_sequence']??0);
            $bs=$br===0?(int)($b['conversation_sequence']??0):(int)($b['ticket_sequence']??0);
            // The commit sequence is authoritative within each stream. Do not
            // let clock skew, equal-second timestamps, or AUTO_INCREMENT IDs
            // move a later committed message ahead of an earlier one.
            if($ar===$br&&$as>0&&$bs>0&&$as!==$bs)return $as<=>$bs;
            $at=(string)($a['created_at']??'');$bt=(string)($b['created_at']??'');
            if($at!==$bt)return strcmp($at,$bt);
            if($ar!==$br)return $ar<=>$br;
            if($as!==$bs&&($as>0||$bs>0))return ($as>0&&$bs>0)?($as<=>$bs):($as>0?-1:1);
            $aid=(int)($a['source_id']??$a['id']??0);$bid=(int)($b['source_id']??$b['id']??0);
            if($aid!==$bid)return $aid<=>$bid;
            return strcmp((string)($a['message_key']??''),(string)($b['message_key']??''));
        });
        foreach((array)$msgs as $msg_cursor){if(!empty($msg_cursor['source_type'])&&$msg_cursor['source_type']==='ai'){$next_ai_before_id=$next_ai_before_id?min($next_ai_before_id,(int)$msg_cursor['source_id']):(int)$msg_cursor['source_id'];if(!empty($msg_cursor['conversation_sequence']))$next_ai_before_sequence=$next_ai_before_sequence?min($next_ai_before_sequence,(int)$msg_cursor['conversation_sequence']):(int)$msg_cursor['conversation_sequence'];}elseif(!empty($msg_cursor['id'])){$next_before_id=$next_before_id?min($next_before_id,(int)$msg_cursor['id']):(int)$msg_cursor['id'];if(!empty($msg_cursor['ticket_sequence']))$next_before_sequence=$next_before_sequence?min($next_before_sequence,(int)$msg_cursor['ticket_sequence']):(int)$msg_cursor['ticket_sequence'];}}
        foreach($msgs as &$msg){
            if(!isset($msg['message_key'])) $msg['message_key']='ticket:'.(int)$msg['id'];
            if(!empty($msg['attachment_name'])){$msg['attachment_expired']=empty($msg['attachment_path'])&&!empty($msg['attachment_deleted_at']);$msg['attachment_url']=(!$msg['attachment_expired']&&class_exists('HC_Live_Support'))?HC_Live_Support::attachment_preview_url($id,(int)$msg['id'],''):'';}
        } unset($msg);
        if($older_page)wp_send_json_success(array('messages'=>$msgs,'has_older_messages'=>$has_older_messages,'has_older_ai_messages'=>$has_older_ai_messages,'next_before_id'=>$next_before_id,'next_ai_before_id'=>$next_ai_before_id,'next_before_sequence'=>$next_before_sequence,'next_ai_before_sequence'=>$next_ai_before_sequence));
        // Incremental polling is deliberately a compact read path. The old code
        // rebuilt the agent directory (including per-agent presence/count queries),
        // SLA linkage and up to 500 customer-history rows on every message poll.
        // Those are workspace metadata and are loaded on initial ticket open only.
        if (!$initial_latest) {
            wp_send_json_success(array(
                'ticket'=>array(
                    'id'=>(int)$ticket->id,
                    'visitor_name'=>self::visitor_label($ticket->visitor_name,$ticket->visitor_email),
                    'visitor_email'=>(string)$ticket->visitor_email,
                    'title'=>(string)$ticket->ai_title,
                    'issue'=>(string)$ticket->issue,
                    'priority'=>(string)$ticket->priority,
                    'status'=>(string)$ticket->status,
                    'assigned_agent_id'=>(int)$ticket->assigned_agent_id,
                    'assigned_agent_name'=>(string)$ticket->assigned_agent_name,
                    'created_at'=>(string)$ticket->created_at,
                    'ai_summary'=>(string)$ticket->ai_summary
                ),
                'messages'=>$msgs,
                'last_id'=>$last_message_cursor,
                'last_ai_id'=>$ai_last,
                'last_sequence'=>$last_message_sequence,
                'last_ai_sequence'=>$ai_last_sequence,
                'can_handle'=>$can_handle,
                'can_assign'=>$can_assign
            ));
        }
        $closed_by=''; if(!empty($ticket->closed_by_agent_id)){$u=get_userdata((int)$ticket->closed_by_agent_id);$closed_by=$u?($u->display_name.' ('.$u->user_email.')'):'';}
        $customer_phone=''; if(!empty($ticket->user_id)){foreach(array('billing_phone','phone','billing_phone_number') as $phone_key){$candidate=trim((string)get_user_meta((int)$ticket->user_id,$phone_key,true));if($candidate!==''){$customer_phone=$candidate;break;}}}
        $agent_ids=self::eligible_support_agent_ids();
        $agents=array();
        if($agent_ids){
            $presence=$wpdb->prefix.'hc_ai_support_presence';
            $fallback_capacity_map=json_decode((string)HC_Core::get_setting('hc_ai_support_agent_capacity_json','{}'),true);
            if(!is_array($fallback_capacity_map))$fallback_capacity_map=array();
            foreach(get_users(array('include'=>$agent_ids,'orderby'=>'display_name','order'=>'ASC')) as $agent_user){
                $agent_id=(int)$agent_user->ID;
                $presence_row=$wpdb->get_row($wpdb->prepare("SELECT is_available,last_seen FROM {$presence} WHERE user_id=%d",$agent_id),ARRAY_A);
                $online=!empty($presence_row['is_available'])&&self::is_presence_fresh($presence_row['last_seen']??'');
                $active_count=function_exists('hck_get_agent_helpcenter_workload_count')
                    ? hck_get_agent_helpcenter_workload_count($agent_id)
                    : (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t} WHERE assigned_agent_id=%d AND status IN ('active','waiting_agent')",$agent_id));
                $capacity=function_exists('hck_get_agent_helpcenter_capacity')
                    ? hck_get_agent_helpcenter_capacity($agent_id)
                    : max(1,min(500,absint($fallback_capacity_map[(string)$agent_id]??1)));
                $agents[]=array('id'=>$agent_id,'name'=>$agent_user->display_name?:$agent_user->user_login,'email'=>(string)$agent_user->user_email,'online'=>(bool)$online,'active'=>$active_count,'capacity'=>$capacity,'helpcenter_workload_available'=>is_numeric($active_count)&&(int)$active_count<PHP_INT_MAX);
            }
        }
        $sla=array('due_at'=>'','overdue'=>false,'due_soon'=>false,'label'=>'SLA not scheduled','detail'=>'A linked HCK ticket is required for an SLA countdown.');
        $links=$wpdb->prefix.'hck_hc_links';$hck=$wpdb->prefix.'hck_tickets';
        if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$links))===$links && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$hck))===$hck){$hr=$wpdb->get_row($wpdb->prepare("SELECT ht.* FROM {$links} hl INNER JOIN {$hck} ht ON ht.id=hl.hck_ticket_id WHERE hl.hc_ticket_id=%d",$id));if($hr){$due=!empty($hr->sla_first_responded_at)?(string)$hr->sla_resolution_due_at:(string)($hr->sla_first_response_due_at?:$hr->sla_resolution_due_at);$ts=$due?self::site_datetime_timestamp($due):null;$now_ts=time();$completed=in_array((string)$hr->status,array('closed','resolved'),true);$over=$ts!==null && $ts<$now_ts && !$completed;$soon=$ts!==null && $ts>=$now_ts && $ts<=$now_ts+HOUR_IN_SECONDS;$sla=array('due_at'=>$due,'remaining_seconds'=>(int)($ts!==null?($ts-$now_ts):0),'overdue'=>(bool)$over,'due_soon'=>(bool)$soon,'completed'=>(bool)$completed,'label'=>$completed?'SLA completed':($over?'SLA overdue':($due?'SLA due '.$due:'SLA not scheduled')),'detail'=>$due?'HCK ticket '.(string)$hr->ticket_number:'No HCK SLA deadline is recorded.');}}
        wp_send_json_success(array('ticket'=>array('id'=>(int)$ticket->id,'visitor_name'=>self::visitor_label($ticket->visitor_name,$ticket->visitor_email),'visitor_email'=>$ticket->visitor_email,'customer_phone'=>$customer_phone,'title'=>(string)$ticket->ai_title,'issue'=>$ticket->issue,'priority'=>$ticket->priority,'status'=>$ticket->status,'assigned_agent_id'=>(int)$ticket->assigned_agent_id,'assigned_agent_name'=>(string)$ticket->assigned_agent_name,'created_at'=>(string)$ticket->created_at,'ai_summary'=>$ticket->ai_summary,'closed_by'=>$closed_by,'closed_by_agent_id'=>(int)($ticket->closed_by_agent_id??0)),'messages'=>$msgs,'last_id'=>$last_message_cursor,'last_ai_id'=>$ai_last,'last_sequence'=>$last_message_sequence,'last_ai_sequence'=>$ai_last_sequence,'has_older_messages'=>$has_older_messages,'has_older_ai_messages'=>$has_older_ai_messages,'next_before_id'=>$next_before_id,'next_ai_before_id'=>$next_ai_before_id,'agents'=>$agents,'can_handle'=>$can_handle,'can_assign'=>$can_assign,'sla'=>$sla,'customer_history'=>self::customer_history((int)$ticket->user_id,(string)$ticket->visitor_email,0)));
    }
    public static function claim() {
        self::agent_guard();
        self::assert_queue_write_access('helpcenter'); global $wpdb; list($t,$m)=self::tables();
        $id=absint($_POST['ticket_id']??0); $uid=get_current_user_id();
        $ticket=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE id=%d",$id));
        if($ticket && in_array((string)$ticket->status,array('queued','active','waiting_agent','waiting_customer','pending_email'),true) && (int)$ticket->assigned_agent_id===0) {
            if(class_exists('HC_Agent_Team_Management') && HC_Agent_Team_Management::is_queue_excluded($uid,'helpcenter')) wp_send_json_error(array('message'=>'You are excluded from the HelpCenter assignment queue. Ask your manager or an administrator to restore queue participation.'),403);
            if(!class_exists('HC_Live_Support')) wp_send_json_error(array('message'=>'The live support assignment service is unavailable. Please refresh and retry.'),503);
            $claimed=HC_Live_Support::claim_queued_ticket($id,$uid);
            if(is_wp_error($claimed)) wp_send_json_error(array('message'=>$claimed->get_error_message(),'code'=>$claimed->get_error_code()),409);
            wp_send_json_success(array('message'=>'Conversation claimed and assigned to you.'));
        }
        if(!$ticket||$ticket->status!=='closed') wp_send_json_error(array('message'=>'This conversation is no longer waiting in the unassigned queue. Refresh the queue and try again.'),409);

        // Closed tickets are shown in each agent's own history. Do not let a
        // guessed ticket ID turn this endpoint into a cross-agent takeover path.
        $closed_by_agent_id=(int)($ticket->closed_by_agent_id??0);
        if($closed_by_agent_id!==$uid&&!self::supervisor()) {
            wp_send_json_error(array('message'=>'You can only reopen a conversation you closed.'),403);
        }

        $capacity_helpers_available = function_exists('hck_acquire_agent_capacity_lock')
            && function_exists('hck_release_agent_capacity_lock')
            && function_exists('hck_get_agent_helpcenter_workload_count')
            && function_exists('hck_get_agent_helpcenter_capacity');
        if (!$capacity_helpers_available) {
            wp_send_json_error(array('message'=>'HelpCenter workload capacity could not be verified. No reopen was made; please retry after the support service is restored.'),503);
        }
        if (!hck_acquire_agent_capacity_lock($uid,3)) {
            wp_send_json_error(array('message'=>'Your HelpCenter workload is being updated. Please retry shortly.'),409);
        }
        $has_capacity_lock = true;
        $load = hck_get_agent_helpcenter_workload_count($uid);
        $capacity = hck_get_agent_helpcenter_capacity($uid);
        if ($load >= PHP_INT_MAX || $capacity < 1) {
            hck_release_agent_capacity_lock($uid);
            $has_capacity_lock = false;
            wp_send_json_error(array('message'=>'Your HelpCenter workload capacity could not be verified. No reopen was made; please retry shortly.'),503);
        }
        if ($load >= $capacity) {
            hck_release_agent_capacity_lock($uid);
            $has_capacity_lock = false;
            wp_send_json_error(array('message'=>'You have reached your HelpCenter conversation capacity (' . $capacity . '). Finish or transfer a conversation before claiming another.'),409);
        }
        if (!class_exists('HC_Realtime') || !method_exists('HC_Realtime','enqueue_ticket_event')
            || !method_exists('HC_Realtime','schedule_outbox_flush') || !HC_Realtime::outbox_storage_ready()) {
            hck_release_agent_capacity_lock($uid);
            $has_capacity_lock = false;
            wp_send_json_error(array('message'=>'The HelpCenter realtime audit queue is not transaction-ready. No reopen was made; please retry shortly.'),503);
        }

        $u=wp_get_current_user(); $now=current_time('mysql');
        if($wpdb->query('START TRANSACTION')===false) {
            if($has_capacity_lock) hck_release_agent_capacity_lock($uid);
            wp_send_json_error(array('message'=>'Ticket reopen could not be started safely. Please retry.'),500);
        }
        // Lock and re-check the closed row before changing ownership. The
        // status update and its system audit event must commit together.
        $locked_ticket=$wpdb->get_row($wpdb->prepare(
            "SELECT id,conversation_id,status,closed_by_agent_id FROM {$t} WHERE id=%d FOR UPDATE",
            $id
        ));
        if(!$locked_ticket || (string)$locked_ticket->status!=='closed' || (int)$locked_ticket->closed_by_agent_id!==$closed_by_agent_id) {
            $wpdb->query('ROLLBACK');
            if($has_capacity_lock) hck_release_agent_capacity_lock($uid);
            wp_send_json_error(array('message'=>'Another agent changed this ticket first. Refresh and try again.'),409);
        }
        $ok=$wpdb->query($wpdb->prepare("UPDATE {$t} SET assigned_agent_id=%d,assigned_agent_name=%s,status='active',closed_at=NULL,closed_by_agent_id=0,last_activity=%s,accepted_at=%s WHERE id=%d AND status='closed' AND closed_by_agent_id=%d",$uid,$u->display_name,$now,$now,$id,$closed_by_agent_id));
        if($ok===false || $ok===0) {
            $wpdb->query('ROLLBACK');
            if($has_capacity_lock) hck_release_agent_capacity_lock($uid);
            wp_send_json_error(array('message'=>'Another agent claimed or changed this ticket first. Refresh and try again.'),409);
        }
        if(!class_exists('HC_Live_Support')) {
            $wpdb->query('ROLLBACK');
            if($has_capacity_lock) hck_release_agent_capacity_lock($uid);
            wp_send_json_error(array('message'=>'The HelpCenter message service is unavailable. No changes were committed.'),503);
        }
        $was_duplicate=false;
        // update_ticket=false keeps this insert inside the surrounding reopen
        // transaction instead of opening/committing a nested transaction.
        $mid=HC_Live_Support::insert_message($id,(int)$locked_ticket->conversation_id,'system',0,'System','Ticket reopened and claimed by '.$u->display_name.'. Previous conversation history is retained.','',$was_duplicate,'not_required',false,false);
        if(!$mid) {
            $wpdb->query('ROLLBACK');
            if($has_capacity_lock) hck_release_agent_capacity_lock($uid);
            wp_send_json_error(array('message'=>'The reopen audit message could not be saved. No changes were committed; please retry.'),500);
        }
        $cursor_updated=$wpdb->query($wpdb->prepare(
            "UPDATE {$t} SET last_message_id=GREATEST(last_message_id,%d) WHERE id=%d AND assigned_agent_id=%d AND status='active'",
            (int)$mid,$id,$uid
        ));
        if($cursor_updated===false || $cursor_updated===0) {
            $wpdb->query('ROLLBACK');
            if($has_capacity_lock) hck_release_agent_capacity_lock($uid);
            wp_send_json_error(array('message'=>'The reopen audit event could not be linked to the ticket. No changes were committed.'),500);
        }
        if(!HC_Realtime::enqueue_ticket_event($id,'ticket.claimed',(int)$mid)) {
            $wpdb->query('ROLLBACK');
            if($has_capacity_lock) hck_release_agent_capacity_lock($uid);
            wp_send_json_error(array('message'=>'The reopen realtime event could not be saved. No changes were committed.'),503);
        }
        if($wpdb->query('COMMIT')===false) {
            $wpdb->query('ROLLBACK');
            if($has_capacity_lock) hck_release_agent_capacity_lock($uid);
            wp_send_json_error(array('message'=>'Ticket reopen could not be committed. Please retry.'),500);
        }
        if($has_capacity_lock) hck_release_agent_capacity_lock($uid);
        HC_Realtime::schedule_outbox_flush();
        HC_Realtime::publish_staff_event('agent.workload', array('agent_id' => $uid));
        if(function_exists('wp_clear_scheduled_hook')) wp_clear_scheduled_hook('hc_ai_escalation_timeout',array($id));
        wp_send_json_success(array('message'=>'Ticket reopened and assigned to you.'));
    }
    private static function send_json_success_fast($data, $started_at = 0) {
        if (!function_exists('fastcgi_finish_request')) wp_send_json_success($data);
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-cache, must-revalidate, max-age=0');
            if ($started_at) header('Server-Timing: app;dur=' . number_format(max(0, (microtime(true) - $started_at) * 1000), 1, '.', ''));
        }
        echo wp_json_encode(array('success' => true, 'data' => $data));
        @fastcgi_finish_request();
        exit;
    }

    /**
     * Low-latency server-side relay for public agent replies.
     * This is transport-only: the normal reply endpoint remains responsible
     * for durable persistence and idempotency in hc_ai_escalation_messages.
     */
    public static function realtime_relay() {
        wp_send_json_error(array('message' => 'Pre-save realtime relay is disabled. Agent replies are published after database commit.'), 410);
        self::agent_guard();
        $id = absint($_POST['ticket_id'] ?? 0);
        $client_id = sanitize_text_field(wp_unslash($_POST['client_message_id'] ?? ''));
        $content = trim(sanitize_textarea_field(wp_unslash($_POST['content'] ?? '')));
        if (!$id || !$content || mb_strlen($content) > 5000) {
            wp_send_json_error(array('message' => 'A valid ticket and public reply are required.'), 400);
        }
        if (!preg_match('/^[A-Za-z0-9._:-]{8,64}$/', $client_id)) {
            wp_send_json_error(array('message' => 'Invalid message delivery ID.'), 400);
        }
        $ticket = self::access_ticket($id);
        if (in_array((string) $ticket->status, array('closed', 'archived', 'converted'), true)) {
            wp_send_json_error(array('message' => 'This ticket is closed or converted.'), 409);
        }
        if (!class_exists('HC_Realtime') || !method_exists('HC_Realtime', 'publish_agent_reply')) {
            wp_send_json_error(array('message' => 'HelpCenter realtime relay is unavailable.'), 503);
        }
        $user = wp_get_current_user();
        $message = array(
            'id' => 0,
            'client_message_id' => $client_id,
            'sender_type' => 'agent',
            'sender_name' => $user->display_name ?: 'Support agent',
            'content' => $content,
            'created_at' => current_time('mysql'),
        );
        $published = HC_Realtime::publish_agent_reply($id, array('ticket_id' => $id, 'message' => $message));
        if (!$published) {
            wp_send_json_error(array('message' => 'Ably did not acknowledge the HelpCenter agent reply. The saved-message recovery path remains active.'), 502);
        }
        wp_send_json_success(array('delivered' => true, 'client_message_id' => $client_id));
    }

    public static function reply() {
        $send_started_at = microtime(true);
        self::agent_guard();
        self::assert_queue_write_access('helpcenter'); global $wpdb; list($t,$m)=self::tables();
        $id=absint($_POST['ticket_id']??0); $text=trim(sanitize_textarea_field(wp_unslash($_POST['message']??'')));
        $client_id=sanitize_text_field(wp_unslash($_POST['client_message_id']??''));
        if(!$text||mb_strlen($text)>5000) wp_send_json_error(array('message'=>'Enter a reply up to 5,000 characters.'));
        $ticket=self::access_ticket($id);
        if(in_array($ticket->status,array('closed','archived','converted'),true)) wp_send_json_error(array('message'=>'This ticket is closed or converted. Continue in its linked HCK ticket.'),409);

        $uid=get_current_user_id();
        if($wpdb->query('START TRANSACTION')===false) wp_send_json_error(array('message'=>'Reply could not be started safely. Please retry.'),500);
        // Lock and re-check the owner inside the write transaction. A transfer
        // that committed after access_ticket() must block this stale request.
        $locked_ticket=$wpdb->get_row($wpdb->prepare(
            "SELECT id,conversation_id,assigned_agent_id,status FROM {$t} WHERE id=%d FOR UPDATE",
            $id
        ));
        if(!$locked_ticket || (int)$locked_ticket->assigned_agent_id!==$uid) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'This conversation is no longer assigned to you. Refresh the ticket before replying.'),409);
        }
        if(in_array((string)$locked_ticket->status,array('closed','archived','converted'),true)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'This ticket was closed or converted before your reply could be saved.'),409);
        }

        // Idempotency lookup is performed after ownership is locked and rechecked.
        if($client_id!=='') {
            $existing=$wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$m} WHERE ticket_id=%d AND client_message_id=%s LIMIT 1",
                $id,$client_id
            ));
            if($existing) {
                if($wpdb->query('COMMIT')===false) {
                    $wpdb->query('ROLLBACK');
                    wp_send_json_error(array('message'=>'The existing reply could not be confirmed. Please refresh the ticket.'),500);
                }
                if(class_exists('HC_Realtime')) HC_Realtime::publish_ticket_event($id,'message.created',(int)$existing->id);
                wp_send_json_success(array('message'=>'Reply was already sent.','message_data'=>array(
                    'id'=>(int)$existing->id,'ticket_sequence'=>(int)($existing->ticket_sequence??0),
                    'source_type'=>'ticket','client_message_id'=>(string)$existing->client_message_id,
                    'message_key'=>'ticket:'.(int)$existing->id,'sender_type'=>'agent',
                    'sender_name'=>$existing->sender_name,'content'=>$existing->content,'created_at'=>$existing->created_at
                )));
            }
        }

        if(!class_exists('HC_Live_Support')) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The HelpCenter message service is unavailable.'),503);
        }
        $now=current_time('mysql'); $u=wp_get_current_user();
        $was_duplicate=false;
        $mid=HC_Live_Support::insert_message($id,(int)$locked_ticket->conversation_id,'agent',(int)$u->ID,(string)$u->display_name,$text,$client_id,$was_duplicate,'not_required',false,false);
        if(!$mid) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Reply could not be saved. Please retry.'),500);
        }
        if($was_duplicate) {
            $wpdb->query('ROLLBACK');
            $existing=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$m} WHERE id=%d AND ticket_id=%d",(int)$mid,$id));
            if($existing) wp_send_json_success(array('message'=>'Reply was already sent.','message_data'=>array(
                'id'=>(int)$existing->id,'ticket_sequence'=>(int)($existing->ticket_sequence??0),
                'source_type'=>'ticket','client_message_id'=>(string)$existing->client_message_id,
                'message_key'=>'ticket:'.(int)$existing->id,'sender_type'=>'agent',
                'sender_name'=>$existing->sender_name,'content'=>$existing->content,'created_at'=>$existing->created_at
            )));
            wp_send_json_error(array('message'=>'Reply could not be confirmed. Please refresh the ticket.'),500);
        }

        $updated=$wpdb->query($wpdb->prepare(
            "UPDATE {$t} SET status=IF(last_message_id<=%d AND status NOT IN ('closed','archived','converted'),'waiting_customer',status),last_message_id=GREATEST(last_message_id,%d),last_activity=GREATEST(COALESCE(last_activity,%s),%s),agent_typing_at=NULL WHERE id=%d AND assigned_agent_id=%d AND status NOT IN ('closed','archived','converted')",
            $mid,$mid,$now,$now,$id,$uid
        ));
        if($updated===false || $updated===0) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'This conversation changed while your reply was being saved. Refresh and try again.'),409);
        }
        if(function_exists('hck_cf_live_enqueue_record')) hck_cf_live_enqueue_record('hc_conversation',$id);
        if(class_exists('HC_Realtime') && !HC_Realtime::enqueue_ticket_event($id,'message.created',$mid)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Reply delivery could not be queued safely. Please retry.'),500);
        }
        $saved_message=$wpdb->get_row($wpdb->prepare(
            "SELECT id,ticket_sequence,client_message_id,sender_name,content,created_at FROM {$m} WHERE id=%d AND ticket_id=%d",
            $mid,$id
        ));
        if(!$saved_message) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The saved reply could not be verified. Please refresh the ticket.'),500);
        }
        if($wpdb->query('COMMIT')===false) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Reply could not be committed. Please retry.'),500);
        }
        if(class_exists('HC_Realtime')) HC_Realtime::schedule_outbox_flush();
        self::send_json_success_fast(array('message'=>'Reply sent.','message_data'=>array(
            'id'=>(int)$saved_message->id,'ticket_sequence'=>(int)$saved_message->ticket_sequence,
            'source_type'=>'ticket','client_message_id'=>(string)$saved_message->client_message_id,
            'message_key'=>'ticket:'.(int)$saved_message->id,'sender_type'=>'agent',
            'sender_name'=>(string)$saved_message->sender_name,'content'=>(string)$saved_message->content,
            'created_at'=>(string)$saved_message->created_at
        )), $send_started_at);
    }

    public static function close() {
        self::agent_guard();
        self::assert_queue_write_access('helpcenter'); global $wpdb; list($t,$m)=self::tables();
        $id=absint($_POST['ticket_id']??0); $ticket=self::access_ticket($id);
        if(in_array($ticket->status,array('closed','archived','converted'),true)) wp_send_json_error(array('message'=>'This ticket is already closed or has been converted to an HCK ticket.'),409);
        $uid=get_current_user_id(); $u=wp_get_current_user(); $now=current_time('mysql');
        if(!class_exists('HC_Realtime') || !method_exists('HC_Realtime','enqueue_ticket_event')
            || !method_exists('HC_Realtime','schedule_outbox_flush') || !HC_Realtime::outbox_storage_ready())
            wp_send_json_error(array('message'=>'The HelpCenter realtime audit queue is not transaction-ready. No close was made; please retry shortly.'),503);
        if($wpdb->query('START TRANSACTION')===false) wp_send_json_error(array('message'=>'Ticket close could not be started safely. Please retry.'),500);
        $locked_ticket=$wpdb->get_row($wpdb->prepare(
            "SELECT id,conversation_id,assigned_agent_id,status FROM {$t} WHERE id=%d FOR UPDATE",
            $id
        ));
        if(!$locked_ticket || (int)$locked_ticket->assigned_agent_id!==$uid) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'This ticket is no longer assigned to you. Refresh the queue.'),409);
        }
        if(in_array((string)$locked_ticket->status,array('closed','archived','converted'),true)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'This ticket was already closed or converted. Refresh the queue.'),409);
        }
        $changed=$wpdb->query($wpdb->prepare(
            "UPDATE {$t} SET status='closed',closed_at=%s,closed_by_agent_id=%d,last_activity=%s,agent_typing_at=NULL WHERE id=%d AND assigned_agent_id=%d AND status=%s",
            $now,$uid,$now,$id,$uid,(string)$locked_ticket->status
        ));
        if($changed===false || $changed===0) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'This ticket changed before it could be closed. Refresh and retry.'),409);
        }
        if(!class_exists('HC_Live_Support')) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The HelpCenter message service is unavailable.'),503);
        }
        $was_duplicate=false;
        $mid=HC_Live_Support::insert_message($id,(int)$locked_ticket->conversation_id,'system',0,'System','This ticket was closed by '.$u->display_name.'.','',$was_duplicate,'not_required',false,false);
        if(!$mid) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The close audit message could not be saved. No changes were committed; please retry.'),500);
        }
        $message_updated=$wpdb->update($t,array('last_message_id'=>(int)$mid),array('id'=>$id,'assigned_agent_id'=>$uid,'status'=>'closed'),array('%d'),array('%d','%d','%s'));
        if($message_updated===false || $message_updated===0) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The close event could not be committed. Please retry.'),500);
        }
        if(!HC_Realtime::enqueue_ticket_event($id,'ticket.closed',(int)$mid)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The close realtime event could not be saved. No changes were committed.'),503);
        }
        if($wpdb->query('COMMIT')===false) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Ticket close could not be committed. Please retry.'),500);
        }

        $mins=max(0,min(240,absint(HC_Core::get_setting('hc_ai_support_assignment_interval_minutes','7'))));
        if($mins) $wpdb->update($wpdb->prefix.'hc_ai_support_presence',array('cooldown_until'=>wp_date('Y-m-d H:i:s',time()+$mins*MINUTE_IN_SECONDS)),array('user_id'=>$uid));
        HC_Realtime::schedule_outbox_flush();
        HC_Realtime::publish_staff_event('agent.workload');
        if(function_exists('wp_clear_scheduled_hook')) wp_clear_scheduled_hook('hc_agent_generate_handover_summary',array((int)$id));
        if(!wp_next_scheduled('hc_agent_generate_handover_summary',array((int)$id))) wp_schedule_single_event(time()+2,'hc_agent_generate_handover_summary',array((int)$id));
        if(class_exists('HC_Live_Support')) HC_Live_Support::dispatch_queue();
        if(function_exists('hck_request_support_assignment_recovery')) hck_request_support_assignment_recovery(2);
        wp_send_json_success(array('message'=>'Ticket closed.'));
    }

    public static function presence() {
        self::agent_guard(); global $wpdb;
        $table=$wpdb->prefix.'hc_ai_support_presence'; $now=current_time('mysql'); $uid=get_current_user_id();
        self::ensure_availability_session_table();
        if(isset($_POST['manual_toggle'])) {
            $available=absint($_POST['available']??0)?1:0;
            $ok=self::set_availability_session($uid,$available?'available':'offline','helpcenter');
            if($ok===false) wp_send_json_error(array('message'=>'Could not save availability. Please try again.'),500);
            if(class_exists('HC_Realtime')) HC_Realtime::publish_agent_event($uid,'agent.presence',array('available'=>(bool)$available));
        } else {
            // Heartbeat never starts or ends a session; refresh/reconnect is not a status change.
            $heartbeat_saved=$wpdb->query($wpdb->prepare(
                "INSERT INTO {$table} (user_id,is_available,last_seen,force_logged_out)
                 VALUES (%d,0,%s,0) ON DUPLICATE KEY UPDATE last_seen=VALUES(last_seen)",
                $uid,
                $now
            ));
            if ($heartbeat_saved === false) {
                error_log('[Support Availability] Agent heartbeat could not be persisted for user ' . (int) $uid . ': ' . $wpdb->last_error);
                wp_send_json_error(array('message'=>'Your availability heartbeat could not be saved. Reconnecting; please retry.'),503);
            }
        }
        $row=$wpdb->get_row($wpdb->prepare("SELECT is_available,force_logged_out,last_seen FROM {$table} WHERE user_id=%d",$uid));
        if (!$row && !empty($wpdb->last_error)) {
            wp_send_json_error(array('message'=>'Agent availability could not be verified. Please retry.'),503);
        }
        $state=$row
            && empty($row->force_logged_out)
            && !empty($row->is_available)
            && self::is_presence_fresh($row->last_seen ?? '', 35);

        // Only an explicit transition to Available triggers immediate routing.
        // Normal 10-second heartbeats keep presence fresh; the minute recovery
        // event handles missed events and cooldown expiry.
        if($state && isset($_POST['manual_toggle'])) {
            if (function_exists('hck_dispatch_unassigned_tickets')) {
                hck_dispatch_unassigned_tickets(20, 'agent_manual_availability');
            }
            if (class_exists('HC_Live_Support')) HC_Live_Support::dispatch_queue();
        } elseif($state && class_exists('HC_Live_Support')) {
            // Keep the heartbeat recovery probe cheap: only invoke the HelpCenter
            // dispatcher when an unassigned waiting ticket actually exists.
            $queue_table=$wpdb->prefix.'hc_ai_escalations';
            $waiting_id=$wpdb->get_var(
                "SELECT id FROM {$queue_table}
                 WHERE status IN ('queued','active','waiting_agent','waiting_customer','pending_email')
                   AND assigned_agent_id=0
                 ORDER BY created_at ASC LIMIT 1"
            );
            if($waiting_id) HC_Live_Support::dispatch_queue();
        }
        $totals=self::availability_totals($uid);
        wp_send_json_success(array_merge(array('online'=>(bool)$state,'available'=>(bool)$state,'server_time'=>$now,'forced_logout'=>!empty($row->force_logged_out)), $totals));
    }

    /**
     * Return a private, self-only profile snapshot for the signed-in agent.
     * Counts are read from each product's own tables; this endpoint never
     * exposes another agent's workload or any customer transcript content.
     */
    public static function profile_data() {
        self::agent_guard();
        global $wpdb;
        $uid = get_current_user_id();
        $user = get_userdata($uid);
        if (!$user) wp_send_json_error(array('message'=>'Your agent account could not be found.'),404);

        $table_exists = function($table) use ($wpdb) {
            $like = method_exists($wpdb,'esc_like') ? $wpdb->esc_like($table) : addcslashes($table,'_%\\');
            return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$like)) === $table;
        };
        list($hc_table,$hc_messages) = self::tables();
        $hck_table = $wpdb->prefix.'hck_tickets';
        $hck_messages = $wpdb->prefix.'hck_ticket_messages';
        $notes_table = self::workspace_table_names()['notes'];

        $hc_active = function_exists('hck_get_agent_helpcenter_workload_count') ? (int)hck_get_agent_helpcenter_workload_count($uid) : null;
        $hck_active = function_exists('hck_get_agent_ticket_workload_count') ? (int)hck_get_agent_ticket_workload_count($uid) : null;
        $hc_capacity = function_exists('hck_get_agent_helpcenter_capacity') ? (int)hck_get_agent_helpcenter_capacity($uid) : null;
        $hck_capacity = function_exists('hck_get_agent_ticket_capacity') ? (int)hck_get_agent_ticket_capacity($uid) : null;
        foreach (array('hc_active','hck_active') as $metric) {
            if ($$metric !== null && (!is_numeric($$metric) || (float)$$metric < 0 || (float)$$metric >= PHP_INT_MAX)) $$metric = null;
        }
        foreach (array('hc_capacity','hck_capacity') as $metric) {
            if ($$metric !== null && (!is_numeric($$metric) || (int)$$metric < 1 || (int)$$metric > 500)) $$metric = null;
        }

        $hc_total = 0; $hc_completed = 0; $hc_replies = 0; $hc_notes = 0;
        if ($table_exists($hc_table)) {
            $hc_total = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$hc_table} WHERE assigned_agent_id=%d",$uid));
            $hc_completed = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$hc_table} WHERE closed_by_agent_id=%d AND status='closed'",$uid));
        }
        if ($table_exists($hc_messages)) {
            $hc_replies = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$hc_messages} WHERE sender_user_id=%d AND sender_type='agent'",$uid));
        }
        if ($table_exists($notes_table)) {
            $hc_notes = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$notes_table} WHERE author_id=%d AND is_deleted=0",$uid));
        }

        $hck_total = 0; $hck_completed = 0; $hck_replies = 0; $hck_notes = 0;
        if ($table_exists($hck_table)) {
            // Match the canonical owner rule: assigned_to is only a fallback when agent_id is empty.
            $hck_scope = "(agent_id=%d OR ((agent_id IS NULL OR agent_id=0) AND assigned_to=%d)) AND (merged_into IS NULL OR merged_into=0)";
            $hck_total = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$hck_table} WHERE {$hck_scope}",$uid,$uid));
            $hck_completed = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$hck_table} WHERE {$hck_scope} AND status IN ('closed','resolved')",$uid,$uid));
        }
        if ($table_exists($hck_messages)) {
            $hck_replies = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$hck_messages} WHERE user_id=%d AND is_admin=1 AND is_internal=0 AND is_system=0",$uid));
            $hck_notes = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$hck_messages} WHERE user_id=%d AND is_admin=1 AND is_internal=1 AND is_system=0",$uid));
        }

        $presence_table = $wpdb->prefix.'hc_ai_support_presence';
        $presence = $table_exists($presence_table)
            ? $wpdb->get_row($wpdb->prepare("SELECT is_available,last_seen,force_logged_out FROM {$presence_table} WHERE user_id=%d",$uid))
            : null;
        $available = $presence && !empty($presence->is_available) && empty($presence->force_logged_out)
            && self::is_presence_fresh($presence->last_seen??'');
        $availability = self::availability_totals($uid);
        $seconds = max(0,(int)($availability['available_seconds_today']??0));
        $hours = (int)floor($seconds/3600);
        $minutes = (int)floor(($seconds%3600)/60);
        $available_label = $hours>0 ? $hours.'h '.$minutes.'m' : $minutes.'m';

        wp_send_json_success(array(
            'user'=>array(
                'id'=>$uid,
                'name'=>(string)($user->display_name?:$user->user_login),
                'login'=>(string)$user->user_login,
                'email'=>(string)$user->user_email,
                'registered'=>(string)$user->user_registered,
                'available'=>(bool)$available,
                'last_seen'=>$presence&&!empty($presence->last_seen)?(string)$presence->last_seen:'Not recorded'
            ),
            'stats'=>array(
                'helpcenter_active'=>$hc_active,
                'helpcenter_capacity'=>$hc_capacity,
                'hck_active'=>$hck_active,
                'hck_capacity'=>$hck_capacity,
                'completed_helpcenter'=>$hc_completed,
                'completed_hck'=>$hck_completed,
                'total_assigned'=>$hc_total+$hck_total,
                'public_replies'=>$hc_replies+$hck_replies,
                'private_notes'=>$hc_notes+$hck_notes,
                'available_today'=>$available_label
            )
        ));
    }

    public static function transfer() {
        self::agent_guard();
        self::assert_queue_write_access('helpcenter');
        global $wpdb;
        list($t,$m)=self::tables();
        $id=absint($_POST['ticket_id']??0);
        $target_id=absint($_POST['agent_id']??0);
        $uid=get_current_user_id();
        $ticket=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE id=%d",$id));
        if(!$ticket || in_array($ticket->status,array('closed','archived','converted'),true)) wp_send_json_error(array('message'=>'This ticket is closed, converted or unavailable.'),404);
        $is_supervisor=self::workspace_note_supervisor();
        if((int)$ticket->assigned_agent_id!==$uid && !$is_supervisor) wp_send_json_error(array('message'=>'Only the assigned agent or a supervisor can reassign this ticket.'),403);

        $ids=self::eligible_support_agent_ids();
        $target=$target_id?get_userdata($target_id):false;
        if($target_id && (!$target || !in_array($target_id,$ids,true))) wp_send_json_error(array('message'=>'Choose an enabled support agent.'),400);
        if($target_id) {
            $presence=$wpdb->prefix.'hc_ai_support_presence';
            $presence_state=$wpdb->get_row($wpdb->prepare("SELECT is_available,last_seen FROM {$presence} WHERE user_id=%d",$target_id),ARRAY_A);
            $online=!empty($presence_state['is_available'])&&self::is_presence_fresh($presence_state['last_seen']??'');
            if(!$online) wp_send_json_error(array('message'=>'That agent is currently unavailable. Ask them to switch to Available and keep their agent session active.'),409);
            $presence_row=$wpdb->get_row($wpdb->prepare("SELECT cooldown_until FROM {$presence} WHERE user_id=%d",$target_id));
            if(!empty($presence_row->cooldown_until) && $presence_row->cooldown_until>current_time('mysql')) wp_send_json_error(array('message'=>'That agent is still in the post-resolution cooldown period.'),409);
        }

        $target_requires_admission=$target_id && $target_id!==(int)$ticket->assigned_agent_id;
        $target_requires_capacity=$target_requires_admission
            && in_array((string)$ticket->status,array('queued','active','waiting_agent'),true);
        $has_capacity_lock=false;
        if($target_requires_admission) {
            if(!function_exists('hck_acquire_agent_capacity_lock') || !function_exists('hck_release_agent_capacity_lock')) {
                wp_send_json_error(array('message'=>'The shared agent workload lock is unavailable. No reassignment was made.'),503);
            }
            if(!hck_acquire_agent_capacity_lock($target_id,3)) {
                wp_send_json_error(array('message'=>'The selected agent workload is being updated. Please retry shortly.'),409);
            }
            $has_capacity_lock=true;
            if(class_exists('HC_Agent_Team_Management')
                && HC_Agent_Team_Management::is_queue_excluded($target_id,'helpcenter')) {
                hck_release_agent_capacity_lock($target_id);
                wp_send_json_error(array('message'=>'The selected agent has been removed from the HelpCenter queue and cannot receive new work.'),409);
            }
            if($target_requires_capacity) {
                $load=(int)hck_get_agent_helpcenter_workload_count($target_id);
                $capacity=(int)hck_get_agent_helpcenter_capacity($target_id);
                if($load>=PHP_INT_MAX||$capacity<1||$capacity>500) {
                    hck_release_agent_capacity_lock($target_id);
                    wp_send_json_error(array('message'=>'The selected agent HelpCenter workload or capacity could not be verified.'),503);
                }
                if($load>=$capacity) {
                    hck_release_agent_capacity_lock($target_id);
                    wp_send_json_error(array('message'=>'The selected agent has reached their HelpCenter conversation capacity (' . $capacity . ').'),409);
                }
            }
        }
        if(!class_exists('HC_Realtime') || !method_exists('HC_Realtime','enqueue_ticket_event')
            || !method_exists('HC_Realtime','schedule_outbox_flush') || !HC_Realtime::outbox_storage_ready()) {
            if($has_capacity_lock) hck_release_agent_capacity_lock($target_id);
            wp_send_json_error(array('message'=>'The HelpCenter realtime audit queue is not transaction-ready. No reassignment was made; please retry shortly.'),503);
        }
        if($wpdb->query('START TRANSACTION')===false) {
            if($has_capacity_lock) hck_release_agent_capacity_lock($target_id);
            wp_send_json_error(array('message'=>'Ticket reassignment could not be started safely. Please retry.'),500);
        }
        $locked_ticket=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE id=%d FOR UPDATE",$id));
        if(!$locked_ticket
            || (int)$locked_ticket->assigned_agent_id!==(int)$ticket->assigned_agent_id
            || (string)$locked_ticket->status!==(string)$ticket->status
            || ((int)$locked_ticket->assigned_agent_id!==$uid && !$is_supervisor)
            || in_array((string)$locked_ticket->status,array('closed','archived','converted'),true)) {
            $wpdb->query('ROLLBACK');
            if($has_capacity_lock) hck_release_agent_capacity_lock($target_id);
            wp_send_json_error(array('message'=>'This ticket changed ownership or status. Refresh the queue before reassigning it.'),409);
        }

        // Presence can change while the queue lock is being acquired. Recheck
        // after the ticket row is locked so an agent who went offline is not
        // assigned a new live conversation from a stale availability snapshot.
        if($target_requires_capacity) {
            $locked_presence=$wpdb->get_row($wpdb->prepare("SELECT is_available,last_seen FROM {$wpdb->prefix}hc_ai_support_presence WHERE user_id=%d",$target_id),ARRAY_A);
            $locked_online=!empty($locked_presence['is_available']) && self::is_presence_fresh($locked_presence['last_seen']??'');
            if(!$locked_online || self::agent_in_cooldown($target_id)) {
                $wpdb->query('ROLLBACK');
                if($has_capacity_lock) hck_release_agent_capacity_lock($target_id);
                wp_send_json_error(array('message'=>'The selected agent is no longer available to receive this conversation.'),409);
            }
        }

        // Recalculate admission after locking the ticket and while holding the
        // target's shared-capacity lock, so a stale source row cannot miscount.
        $target_requires_capacity=$target_id && $target_id!==(int)$locked_ticket->assigned_agent_id
            && in_array((string)$locked_ticket->status,array('queued','active','waiting_agent'),true);
        if($target_requires_capacity) {
            $active=function_exists('hck_get_agent_helpcenter_workload_count')
                ? hck_get_agent_helpcenter_workload_count($target_id,$id)
                : (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t} WHERE assigned_agent_id=%d AND status IN ('active','waiting_agent') AND id<>%d",$target_id,$id));
            $capacity=function_exists('hck_get_agent_helpcenter_capacity')
                ? hck_get_agent_helpcenter_capacity($target_id)
                : 1;
            if($active >= $capacity) {
                $wpdb->query('ROLLBACK');
                if($has_capacity_lock) hck_release_agent_capacity_lock($target_id);
                wp_send_json_error(array('message'=>'That agent has reached their HelpCenter conversation capacity (' . $capacity . ').'),409);
            }
        }

        $old_name=$locked_ticket->assigned_agent_name?:'Unassigned';
        $new_name=$target?($target->display_name?:$target->user_login):'Unassigned';
        $now=current_time('mysql');
        $status=$target
            ? (in_array((string)$locked_ticket->status,array('pending_email','waiting_customer'),true)?(string)$locked_ticket->status:'active')
            : (in_array((string)$locked_ticket->status,array('pending_email','waiting_customer'),true)?(string)$locked_ticket->status:'queued');
        $original_queue_start=(string)($locked_ticket->queue_started_at?:$locked_ticket->created_at);
        $updated=$wpdb->query($wpdb->prepare(
            "UPDATE {$t} SET assigned_agent_id=%d,assigned_agent_name=%s,status=%s,agent_typing_at=NULL,last_agent_seen_at=NULL,accepted_at=IF(%d=1,%s,NULL),last_activity=%s,queue_started_at=%s WHERE id=%d AND assigned_agent_id=%d AND status=%s",
            $target?(int)$target->ID:0,$new_name,$status,$target?1:0,$now,$now,$original_queue_start,
            $id,(int)$locked_ticket->assigned_agent_id,(string)$locked_ticket->status
        ));
        if($updated===false || $updated===0) {
            $wpdb->query('ROLLBACK');
            if($has_capacity_lock) hck_release_agent_capacity_lock($target_id);
            wp_send_json_error(array('message'=>'Ticket reassignment failed or the ticket changed. Refresh and retry.'),409);
        }

        // Keep the system transfer message, ticket cursor and realtime outbox
        // in the same transaction as the ownership change.
        if(!class_exists('HC_Live_Support')) {
            $wpdb->query('ROLLBACK');
            if($has_capacity_lock) hck_release_agent_capacity_lock($target_id);
            wp_send_json_error(array('message'=>'The HelpCenter message service is unavailable. No reassignment was committed.'),503);
        }
        $transfer_message_duplicate=false;
        $transfer_message_id=HC_Live_Support::insert_message(
            $id,(int)$locked_ticket->conversation_id,'system',0,'System',
            'Ticket reassigned from '.$old_name.' to '.$new_name.'.','',
            $transfer_message_duplicate,'not_required',false,false
        );
        if(!$transfer_message_id) {
            $wpdb->query('ROLLBACK');
            if($has_capacity_lock) hck_release_agent_capacity_lock($target_id);
            wp_send_json_error(array('message'=>'The transfer audit message could not be saved. No reassignment was committed.'),500);
        }
        $cursor_updated=$wpdb->query($wpdb->prepare(
            "UPDATE {$t} SET last_message_id=GREATEST(last_message_id,%d) WHERE id=%d AND assigned_agent_id=%d AND status=%s",
            (int)$transfer_message_id,$id,$target?(int)$target->ID:0,$status
        ));
        if($cursor_updated===false || $cursor_updated===0) {
            $wpdb->query('ROLLBACK');
            if($has_capacity_lock) hck_release_agent_capacity_lock($target_id);
            wp_send_json_error(array('message'=>'The transfer audit message could not be linked to the ticket. No reassignment was committed.'),500);
        }
        if(!HC_Realtime::enqueue_ticket_event($id,'message.created',(int)$transfer_message_id)
            || !HC_Realtime::enqueue_ticket_event($id,'ticket.transferred',(int)$transfer_message_id)) {
            $wpdb->query('ROLLBACK');
            if($has_capacity_lock) hck_release_agent_capacity_lock($target_id);
            wp_send_json_error(array('message'=>'The transfer event could not be queued safely. No reassignment was committed.'),503);
        }
        if($wpdb->query('COMMIT')===false) {
            $wpdb->query('ROLLBACK');
            if($has_capacity_lock) hck_release_agent_capacity_lock($target_id);
            wp_send_json_error(array('message'=>'Ticket reassignment could not be committed. Please refresh the ticket before retrying.'),500);
        }
        if($has_capacity_lock) hck_release_agent_capacity_lock($target_id);
        if(class_exists('HC_Realtime')) {
            HC_Realtime::schedule_outbox_flush();
            HC_Realtime::publish_staff_event('agent.workload');
        }
        $ticket=$locked_ticket;
        if($target) wp_clear_scheduled_hook('hc_ai_escalation_timeout',array((int)$id));
        if($target_id) {
            $wpdb->update($t,array('ai_summary'=>'','ai_summary_at'=>null),array('id'=>$id),array('%s','%s'),array('%d'));
            $links=$wpdb->prefix.'hck_hc_links';
            if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$links))===$links) {
                $hid=(int)$wpdb->get_var($wpdb->prepare("SELECT hck_ticket_id FROM {$links} WHERE hc_ticket_id=%d LIMIT 1",$id));
                if($hid) delete_option('hck_ticket_ai_summary_'.$hid);
            }
        }
        if($target && $target_id!==(int)$ticket->assigned_agent_id && class_exists('HC_Web_Push')) {
            HC_Web_Push::send('agent',$target_id,'Support ticket assigned','A customer conversation has been transferred to you.',home_url('/support-agent/?tab=assigned&ticket='.(int)$id),'hc-agent-transfer-'.$id.'-'.$now,$id,$now);
        }
        if(!$target && class_exists('HC_Live_Support')) HC_Live_Support::dispatch_queue();
        if(function_exists('hck_request_support_assignment_recovery')) hck_request_support_assignment_recovery(2);
        if(function_exists('wp_clear_scheduled_hook')) wp_clear_scheduled_hook('hc_agent_generate_handover_summary',array($id));
        wp_schedule_single_event(time()+2,'hc_agent_generate_handover_summary',array($id));
        wp_send_json_success(array('message'=>'Ticket assigned to '.$new_name.'. A fresh AI handover summary is being prepared.','agent_id'=>$target?(int)$target->ID:0,'agent_name'=>$new_name));
    }

    public static function generate_ticket_title_job($ticket_id) {
        global $wpdb; $id=absint($ticket_id); if(!$id) return; if(!class_exists('HC_AI')){set_transient('hc_ticket_title_retry_'.$id,1,HOUR_IN_SECONDS);return;}
        $table=$wpdb->prefix.'hc_ai_escalations';
        $ticket=$wpdb->get_row($wpdb->prepare("SELECT id,issue,ai_title FROM {$table} WHERE id=%d",$id));
        if(!$ticket) return;
        // Titles are generated once only. Never overwrite an agent-edited or existing title.
        if(trim((string)$ticket->ai_title)!=='') return;
        $issue=trim(wp_strip_all_tags((string)$ticket->issue)); if($issue==='') return;
        try { $answer=HC_AI::chat_model(array(
            array('role'=>'system','content'=>'Create one concise customer-support case title from the customer concern. Return only the title, 4 to 9 words, no quotes, no ticket number, no customer name, no invented details.'),
            array('role'=>'user','content'=>$issue)
        )); } catch (Throwable $e) { error_log('[HelpCenter] AI ticket-title generation failed for '.$id.': '.$e->getMessage()); set_transient('hc_ticket_title_retry_'.$id,1,15*MINUTE_IN_SECONDS); return; }
        if(is_wp_error($answer) || !is_string($answer)) { set_transient('hc_ticket_title_retry_'.$id,1,15*MINUTE_IN_SECONDS); return; }
        $title=trim(wp_strip_all_tags($answer)); $title=preg_replace('/^[\"\'“”]+|[\"\'“”]+$/u','',$title); $title=preg_replace('/\s+/u',' ',$title);
        if($title==='' || mb_strlen($title)>180 || preg_match('/^(as an ai|title:|customer concern:)/i',$title)) { set_transient('hc_ticket_title_retry_'.$id,1,15*MINUTE_IN_SECONDS); return; }
        delete_transient('hc_ticket_title_retry_'.$id);
        $wpdb->query($wpdb->prepare("UPDATE {$table} SET ai_title=%s WHERE id=%d AND (ai_title IS NULL OR ai_title='')",$title,$id));
        $saved_title=(string)$wpdb->get_var($wpdb->prepare("SELECT ai_title FROM {$table} WHERE id=%d",$id));
        if($saved_title!==$title) return;
        // If the live conversation was already converted, keep the linked HCK
        // ticket subject in sync with this single persisted case title.
        $links=$wpdb->prefix.'hck_hc_links'; $hck=$wpdb->prefix.'hck_tickets';
        if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$links))===$links && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$hck))===$hck){
            $hck_id=(int)$wpdb->get_var($wpdb->prepare("SELECT hck_ticket_id FROM {$links} WHERE hc_ticket_id=%d LIMIT 1",$id));
            if($hck_id){$subject=sanitize_text_field('HelpCenter follow-up: '.$title);$wpdb->update($hck,array('subject'=>$subject,'updated_at'=>current_time('mysql')),array('id'=>$hck_id),array('%s','%s'),array('%d'));}
        }
        if(class_exists('HC_Realtime')) HC_Realtime::publish_ticket_event($id,'ticket.title_updated',0);
    }

    public static function update_ticket_title() {
        self::agent_guard();
        self::assert_queue_write_access('helpcenter'); global $wpdb; list($t)=self::tables();
        $id=absint($_POST['ticket_id']??0);
        $title=sanitize_text_field(wp_unslash($_POST['title']??''));
        $title=trim(preg_replace('/\s+/u',' ',$title));
        if(!$id||$title===''||mb_strlen($title)>180) wp_send_json_error(array('message'=>'Enter a title between 1 and 180 characters.'),400);
        $ticket=self::access_ticket($id,true);
        if(!$ticket) wp_send_json_error(array('message'=>'Conversation not found.'),404);
        $uid=get_current_user_id();
        if($wpdb->query('START TRANSACTION')===false) wp_send_json_error(array('message'=>'Ticket title update could not be started safely. Please retry.'),500);
        $locked_ticket=$wpdb->get_row($wpdb->prepare(
            "SELECT id,assigned_agent_id,status,closed_by_agent_id FROM {$t} WHERE id=%d FOR UPDATE",
            $id
        ));
        $is_assigned=$locked_ticket&&(int)$locked_ticket->assigned_agent_id===$uid;
        $is_closed_owner=$locked_ticket&&(string)$locked_ticket->status==='closed'&&(int)$locked_ticket->closed_by_agent_id===$uid;
        if(!$is_assigned&&!$is_closed_owner) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'This ticket is no longer assigned to you or is no longer editable. Refresh the workspace.'),403);
        }
        $where=$is_assigned
            ? array('id'=>$id,'assigned_agent_id'=>$uid)
            : array('id'=>$id,'status'=>'closed','closed_by_agent_id'=>$uid);
        $where_formats=$is_assigned?array('%d','%d'):array('%d','%s','%d');
        $updated=$wpdb->update($t,array('ai_title'=>$title),$where,array('%s'),$where_formats);
        if($updated===false) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The ticket title could not be saved.'),500);
        }
        // Keep only linked automatic HelpCenter follow-up subjects in sync.
        $links=$wpdb->prefix.'hck_hc_links'; $hck=$wpdb->prefix.'hck_tickets';
        if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$links))===$links && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$hck))===$hck) {
            $hid=(int)$wpdb->get_var($wpdb->prepare("SELECT hck_ticket_id FROM {$links} WHERE hc_ticket_id=%d LIMIT 1",$id));
            if($hid) {
                $old=(string)$wpdb->get_var($wpdb->prepare("SELECT subject FROM {$hck} WHERE id=%d",$hid));
                if(stripos($old,'HelpCenter follow-up:')===0) {
                    $hck_updated=$wpdb->update($hck,array('subject'=>'HelpCenter follow-up: '.$title,'updated_at'=>current_time('mysql')),array('id'=>$hid),array('%s','%s'),array('%d'));
                    if($hck_updated===false) {
                        $wpdb->query('ROLLBACK');
                        wp_send_json_error(array('message'=>'The linked HCK follow-up title could not be synchronized.'),500);
                    }
                }
            }
        }
        if($wpdb->query('COMMIT')===false) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The ticket title could not be committed. Please retry.'),500);
        }
        if(class_exists('HC_Realtime')) HC_Realtime::publish_ticket_event($id,'ticket.title_updated',0);
        wp_send_json_success(array('title'=>$title));
    }

    public static function generate_handover_summary_job($ticket_id){
        global $wpdb;list($t,$m)=self::tables();$id=absint($ticket_id);if(!$id||!class_exists('HC_AI')||!method_exists('HC_AI','chat_model'))return;
        $ticket=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE id=%d",$id));if(!$ticket)return;
        $summary_basis_activity=(string)$ticket->last_activity;
        $events=array();if(class_exists('HC_Live_Support'))foreach(HC_Live_Support::get_ticket_ai_history($ticket,0,1500) as $a)$events[]=array('at'=>(string)$a['created_at'],'text'=>(($a['role']==='user'?'Customer':'AI assistant').': '.wp_strip_all_tags((string)$a['content'])));
        $rows=$wpdb->get_results($wpdb->prepare("SELECT sender_type,sender_name,content,created_at FROM {$m} WHERE ticket_id=%d AND sender_name<>'AI Ticket Summary' ORDER BY id ASC LIMIT 1000",$id));foreach((array)$rows as $r){$label=$r->sender_type==='visitor'?'Customer':($r->sender_type==='system'?'System':($r->sender_type==='internal_note'?'Internal agent note (staff-only)':'Support agent '.$r->sender_name));$events[]=array('at'=>(string)$r->created_at,'text'=>$label.': '.wp_strip_all_tags((string)$r->content));}
        usort($events,function($a,$b){return strcmp($a['at'],$b['at']);});$transcript=implode("\n",array_slice(array_column($events,'text'),-180));if($transcript==='')return;
        try{$summary=HC_AI::chat_model(array(array('role'=>'system','content'=>'You are a senior customer-support case analyst. Produce a complete, concise, factual Markdown case summary with exactly these sections: ## Customer\'s original issue, ## Investigation and agent actions, ## Final resolution and outcome, ## Outstanding items. Start by stating in one sentence what the customer contacted support about. In Investigation and agent actions, describe what the agent actually checked, verified, explained, requested, or changed, in chronological order. In Final resolution and outcome, state what finally happened and the exact resolution communicated or action completed, distinguishing a promise from a completed action. If the transcript does not confirm a final outcome, write **No final resolution was recorded** and explain what remains pending. Never infer that the customer is satisfied or that an issue is fixed without evidence. Preserve exact order IDs, products, amounts, dates and reference numbers only when present. Treat internal notes as staff-only evidence; do not present them as statements made to the customer. Use only verified transcript facts.'),array('role'=>'user','content'=>"Ticket issue: ".(string)$ticket->issue."\n\nChronological transcript:\n".$transcript)));}catch(Throwable $e){error_log('[HelpCenter] Background handover summary failed for ticket '.$id.': '.$e->getMessage());return;}
        if(is_wp_error($summary)||!is_string($summary)||trim($summary)===''){error_log('[HelpCenter] Background handover summary provider error for ticket '.$id.': '.(is_wp_error($summary)?$summary->get_error_message():'Empty response'));return;}
        $fresh=$wpdb->get_row($wpdb->prepare("SELECT status,last_activity FROM {$t} WHERE id=%d",$id));
        if(!$fresh || (string)$fresh->last_activity!==$summary_basis_activity){error_log('[HelpCenter] Discarded stale handover summary for ticket '.$id.' because the conversation changed during generation.');return;}
        $now=current_time('mysql');$summary=mb_substr(trim($summary),0,8000);$wpdb->update($t,array('ai_summary'=>$summary,'ai_summary_at'=>$now),array('id'=>$id),array('%s','%s'),array('%d'));
        $links=$wpdb->prefix.'hck_hc_links';$hck=$wpdb->prefix.'hck_tickets';
        if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$links))===$links && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$hck))===$hck){$hck_id=(int)$wpdb->get_var($wpdb->prepare("SELECT hck_ticket_id FROM {$links} WHERE hc_ticket_id=%d LIMIT 1",$id));if($hck_id)update_option('hck_ticket_ai_summary_'.$hck_id,array('summary'=>$summary,'generated_at'=>$now,'source'=>'helpcenter_agent_handover'),false);}
        if((string)$ticket->status==='closed'){$summary_duplicate=false;$note_prefix='AI handover summary:';$note=$note_prefix."\n\n".$summary;$existing_note=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$m} WHERE ticket_id=%d AND sender_type='internal_note' AND content LIKE %s ORDER BY id DESC LIMIT 1",$id,$wpdb->esc_like($note_prefix).'%'));if($existing_note)$wpdb->update($m,array('content'=>$note,'created_at'=>$now),array('id'=>$existing_note),array('%s','%s'),array('%d'));else{if(class_exists('HC_Live_Support'))HC_Live_Support::insert_message($id,(int)$ticket->conversation_id,'internal_note',0,'AI Ticket Summary',$note,'', $summary_duplicate,'not_required',true,false);}}
        if(class_exists('HC_Realtime'))HC_Realtime::publish_ticket_event($id,'ticket.summary_updated',0);
    }

    public static function generate_summary() {
        self::guard();
        self::assert_queue_write_access('helpcenter');
        global $wpdb;
        list($t,$m)=self::tables();
        $id=absint($_POST['ticket_id']??0);
        if (!$id) wp_send_json_error(array('message'=>'Invalid ticket.'),400);
        // A summary contains customer data and transcript-derived details. Keep
        // the same assignment/own-closed/supervisor boundary as the ticket view.
        $ticket=self::access_ticket_for_note($id);
        // AI summaries are available to authorized support staff whenever the AI provider is configured.
        if(!class_exists('HC_AI') || !method_exists('HC_AI','chat_model')) wp_send_json_error(array('message'=>'The configured AI provider is unavailable.'),503);
        $events=array();
        if(class_exists('HC_Live_Support')) {
            foreach(HC_Live_Support::get_ticket_ai_history($ticket,0,1500) as $a) {
                $events[]=array('at'=>(string)$a['created_at'],'text'=>(($a['role']==='user'?'Customer':'AI assistant').': '.wp_strip_all_tags((string)$a['content'])));
            }
        }
        $rows=$wpdb->get_results($wpdb->prepare("SELECT sender_type,sender_name,content,created_at FROM {$m} WHERE ticket_id=%d AND sender_name<>'AI Ticket Summary' ORDER BY id ASC LIMIT 1000",$id));
        foreach((array)$rows as $r) {
            $label=$r->sender_type==='visitor'?'Customer':($r->sender_type==='system'?'System':($r->sender_type==='internal_note'?'Internal agent note (staff-only)':'Support agent '.$r->sender_name));
            $events[]=array('at'=>(string)$r->created_at,'text'=>$label.': '.wp_strip_all_tags((string)$r->content));
        }
        usort($events,function($a,$b){return strcmp($a['at'],$b['at']);});
        $history=array_slice(array_column($events,'text'),-180);
        $prompt="Create a complete, concise internal case summary in Markdown with exactly these sections: ## Customer's original issue, ## Investigation and agent actions, ## Final resolution and outcome, ## Outstanding items. Start by stating what the customer contacted support about. Explain what the agent actually checked, verified, explained, requested or changed. State exactly what finally happened and distinguish completed actions from promises. If no final outcome is confirmed, write **No final resolution was recorded** and identify what remains pending. Never claim the issue is fixed or the customer is satisfied without transcript evidence. Include exact order IDs, products, amounts, dates and reference numbers only when present. Internal agent notes are staff-only evidence and must not be described as customer-facing statements. Use only verified transcript facts; do not invent facts.\n\nTicket issue: ".(string)$ticket->issue."\nTicket status: ".(string)$ticket->status."\n\nChronological transcript:\n".implode("\n",$history);
        try {
            $summary=HC_AI::chat_model(array(
                array('role'=>'system','content'=>'You are a precise internal customer-support case summarizer. Do not reply to the customer. Produce a Markdown handover summary using only facts in the transcript.'),
                array('role'=>'user','content'=>$prompt)
            ));
        } catch (Throwable $e) {
            error_log('[HelpCenter] Agent summary exception for ticket '.$id.': '.$e->getMessage());
            wp_send_json_error(array('message'=>'The AI provider failed while generating the summary. Check the HelpCenter PHP error log for details.'),502);
        }
        if(is_wp_error($summary)||!is_string($summary)||trim($summary)==='') {
            $reason=is_wp_error($summary)?$summary->get_error_message():'The AI provider returned an empty summary.';
            error_log('[HelpCenter] Agent summary provider error for ticket '.$id.': '.$reason);
            wp_send_json_error(array('message'=>$reason),502);
        }
        $summary=mb_substr(trim($summary),0,8000);
        $now=current_time('mysql');
        $wpdb->update($t,array('ai_summary'=>$summary,'ai_summary_at'=>$now),array('id'=>$id),array('%s','%s'),array('%d'));
        wp_send_json_success(array('summary'=>$summary,'generated_at'=>$now));
    }

    public static function text_assist() {
        self::agent_guard();
        $text = trim(sanitize_textarea_field(wp_unslash($_POST['text'] ?? '')));
        $mode = sanitize_key($_POST['mode'] ?? 'grammar');
        if ($text === '') wp_send_json_error(array('message' => 'Enter text first.'));
        if (!in_array($mode, array('grammar','expand','context'), true)) $mode = 'grammar';
        $instructions = array(
            'grammar' => 'You are a proofreading engine. Your only task is to correct the exact text supplied by the user. Fix spelling, grammar, punctuation, capitalization and awkward sentence construction. Preserve meaning, facts, names, amounts, dates, tone and commitments. Do not answer the text, do not ask questions, do not request more information, do not add explanations, and do not use a knowledge base. If the input is already correct, return it unchanged. Output only the corrected text.',
            'expand' => 'You are a text expansion editor. Expand ONLY the supplied draft into a clearer, more complete and professionally worded version. Stay strictly within the meaning and facts already present in that draft. Do not use ticket history, external context, assumptions or invented details. Do not answer the draft or ask follow-up questions. Output only the expanded text.',
            'context' => 'You are a customer-support reply editor. Rewrite the supplied draft using only relevant facts from the supplied conversation context. Do not invent facts, dates, refunds, actions or commitments. Do not ask the customer for information unless the draft/context explicitly requires it. Output only the rewritten reply.'
        );
        $context = '';
        if ($mode === 'context') {
            global $wpdb;
            list($t, $m) = self::tables();
            $id = absint($_POST['ticket_id'] ?? 0);
            $ticket = self::access_ticket($id);
            $rows = $wpdb->get_results($wpdb->prepare("SELECT sender_type,content FROM {$m} WHERE ticket_id=%d ORDER BY ticket_sequence DESC LIMIT 20", $id));
            $context = "\n\nConversation context (reference only):\n";
            foreach (array_reverse((array)$rows) as $row) $context .= $row->sender_type . ': ' . wp_strip_all_tags($row->content) . "\n";
            if (!empty($ticket->conversation_id)) {
                $ai = $wpdb->get_results($wpdb->prepare("SELECT role,content FROM {$wpdb->prefix}hc_ai_messages WHERE conversation_id=%d ORDER BY conversation_sequence DESC LIMIT 20", (int)$ticket->conversation_id));
                foreach (array_reverse((array)$ai) as $row) $context .= ($row->role === 'user' ? 'Customer' : 'AI Assistant') . ': ' . wp_strip_all_tags($row->content) . "\n";
            }
        }
        if (!class_exists('HC_AI')) wp_send_json_error(array('message' => 'AI text assistance is not configured.'));
        // Grammar and expansion receive only the draft. Ticket context is deliberately excluded.
        $messages = array(
            array('role' => 'system', 'content' => $instructions[$mode]),
            array('role' => 'user', 'content' => "TEXT TO EDIT:\n" . $text . $context)
        );
        $result = HC_AI::chat_model($messages, true);
        if (is_wp_error($result) || !is_string($result) || trim($result) === '') wp_send_json_error(array('message' => 'The text editor could not process this draft. Please retry.'), 502);
        $result = trim(preg_replace('/^```(?:text|markdown)?\s*|\s*```$/i', '', trim($result)));
        wp_send_json_success(array('text' => $result));
    }

    /** Load a customer's prior HCK ticket in the same agent workspace, after validating it belongs to the currently assigned customer. */
    public static function hck_previous_ticket_detail() {
        self::agent_guard();
        if (!function_exists('hck_get_ticket') || !function_exists('hck_get_messages')) wp_send_json_error(array('message'=>'HCK ticket integration is unavailable.'),503);
        $hc_id=absint($_POST['current_hc_ticket_id']??0); $hck_id=absint($_POST['ticket_id']??0);
        global $wpdb; $current_table=$wpdb->prefix.'hc_ai_escalations';
        $current=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$current_table} WHERE id=%d",$hc_id));
        if(!$current) wp_send_json_error(array('message'=>'The source HelpCenter conversation could not be found.'),404);
        $owns_context=(int)$current->assigned_agent_id===get_current_user_id() || ((string)$current->status==='closed' && (int)$current->closed_by_agent_id===get_current_user_id());
        $has_agent_read_access=current_user_can('hc_manage_ai_escalations') || current_user_can('hck_view_tickets') || self::supervisor();
        if(!$owns_context && !$has_agent_read_access) wp_send_json_error(array('message'=>'You do not have permission to view this customer history.'),403);
        $ticket=hck_get_ticket($hck_id);
        if (!$ticket || !empty($ticket->merged_into)) wp_send_json_error(array('message'=>'Previous ticket not found.'),404);
        $current_uid=(int)$current->user_id; $old_uid=function_exists('hck_get_ticket_user_id')?hck_get_ticket_user_id($ticket):(int)($ticket->user_id??0);
        $current_email=strtolower(trim((string)$current->visitor_email)); $old_email=strtolower(trim((string)($ticket->customer_email??'')));
        if (!(($current_uid>0 && $old_uid===$current_uid) || ($current_email!=='' && $old_email!=='' && hash_equals($current_email,$old_email)))) wp_send_json_error(array('message'=>'This ticket does not belong to the current customer.'),403);
        $agent_id=function_exists('hck_get_ticket_agent_id')?absint(hck_get_ticket_agent_id($ticket)):0;
        if(!$agent_id) $agent_id=absint($ticket->agent_id??0);
        if(!$agent_id) $agent_id=absint($ticket->assigned_to??0);
        $can_handle=function_exists('hck_user_can_handle_ticket')?hck_user_can_handle_ticket($ticket):($agent_id===get_current_user_id());
        $can_claim=($agent_id===0 && absint($ticket->agent_id??0)===0 && absint($ticket->assigned_to??0)===0 && in_array((string)$ticket->status,array('open','in_progress','awaiting_reply'),true));
        if (function_exists('hck_user_can_access_ticket') && !hck_user_can_access_ticket($ticket) && !$can_claim) wp_send_json_error(array('message'=>'You do not have permission to view this ticket.'),403);
        $can_view_staff_transcript=function_exists('hck_user_can_view_staff_ticket') && hck_user_can_view_staff_ticket($ticket,get_current_user_id());
        $messages=hck_get_messages($hck_id,$can_view_staff_transcript);
        // Customer ownership and the unassigned-ticket preview path grant access
        // only to the public transcript. Internal notes and handoff briefs require
        // explicit ticket-specific staff visibility (assigned agent or supervisor).
        if(!$can_view_staff_transcript) $messages=array_values(array_filter((array)$messages,static function($message){return empty($message->is_internal);}));
        $out=array(); $handoff_brief='';
        $attachments_by_message=function_exists('hck_get_attachments_for_messages')?hck_get_attachments_for_messages(wp_list_pluck($messages,'id')):array();
        foreach ((array)$messages as $m) {
            if (!empty($m->is_internal) && (string)($m->sender_name??'')==='HelpCenter Handoff Brief') $handoff_brief=(string)$m->message;
            $attachments=array(); foreach ((array)($attachments_by_message[(int)$m->id]??(function_exists('hck_get_attachments')?hck_get_attachments((int)$m->id):array())) as $att) $attachments[]=array('filename'=>(string)$att->filename,'mime'=>(string)((wp_check_filetype((string)$att->filename)['type']??'')?:($att->file_type??'')),'size'=>(int)($att->file_size??0),'url'=>function_exists('hck_attachment_url')?hck_attachment_url($att):'');
            $edited_by=!empty($m->edited_by)?get_userdata((int)$m->edited_by):false; $deleted_by=!empty($m->deleted_by)?get_userdata((int)$m->deleted_by):false;
            $can_edit_note=$can_view_staff_transcript && !empty($m->is_internal) && empty($m->is_system) && empty($m->is_deleted) && ((int)$m->user_id===get_current_user_id() || (function_exists('hck_is_supervisor_user') ? hck_is_supervisor_user() : current_user_can('manage_options'))) && !in_array((string)($m->sender_name??''),array('HelpCenter Handoff Brief','AI Ticket Summary'),true);
            $out[]=array('id'=>(int)$m->id,'user_id'=>(int)($m->user_id??0),'sender_type'=>(string)($m->sender_type??(!empty($m->is_admin)?'agent':'customer')),'sender_name'=>(string)($m->sender_name??''),'message'=>(string)$m->message,'created_at'=>(string)$m->created_at,'is_admin'=>(int)$m->is_admin,'is_internal'=>(int)$m->is_internal,'is_system'=>(int)$m->is_system,'edited_at'=>(string)($m->edited_at??''),'edited_by_name'=>$edited_by?($edited_by->display_name?:$edited_by->user_login):'','is_deleted'=>(int)($m->is_deleted??0),'deleted_at'=>(string)($m->deleted_at??''),'deleted_by_name'=>$deleted_by?($deleted_by->display_name?:$deleted_by->user_login):'','can_edit'=>$can_edit_note,'attachments'=>$attachments);
        }
        $due=!empty($ticket->sla_first_responded_at)?(string)($ticket->sla_resolution_due_at??''):(string)(($ticket->sla_first_response_due_at??'')?:($ticket->sla_resolution_due_at??''));
        $due_ts=$due?self::site_datetime_timestamp($due):null; $now=time(); $completed=in_array((string)$ticket->status,array('resolved','closed'),true); $overdue=$due_ts!==null && $due_ts<$now && !$completed;
        update_user_meta(get_current_user_id(),'hck_agent_last_seen_'.$hck_id,current_time('mysql'));
        $saved_summary=get_option('hck_ticket_ai_summary_'.$hck_id,array()); $ai_summary=$can_view_staff_transcript&&is_array($saved_summary)?(string)($saved_summary['summary']??''):'';
        $logs_table=$wpdb->prefix.'hck_ticket_logs'; $logs=$wpdb->get_results($wpdb->prepare("SELECT id,user_id,action,details,created_at FROM {$logs_table} WHERE ticket_id=%d ORDER BY id ASC LIMIT 100",$hck_id),ARRAY_A); $activity=array(); foreach((array)$logs as $log){if(!$can_view_staff_transcript&&in_array((string)($log['action']??''),array('internal_note','internal_note_edited','internal_note_deleted'),true))continue;$actor=!empty($log['user_id'])?get_userdata((int)$log['user_id']):false;$activity[]=array('title'=>ucwords(str_replace('_',' ',(string)$log['action'])),'detail'=>(string)$log['details'],'actor'=>$actor?($actor->display_name?:$actor->user_login):'System','created_at'=>(string)$log['created_at']);}
        wp_send_json_success(array('ticket'=>array('id'=>$hck_id,'number'=>function_exists('hck_get_ticket_number')?hck_get_ticket_number($ticket):(string)$ticket->ticket_number,'subject'=>(string)$ticket->subject,'status'=>(string)$ticket->status,'priority'=>(string)$ticket->priority,'customer_name'=>(string)($ticket->customer_name??$current->visitor_name),'customer_email'=>(string)($ticket->customer_email??$current->visitor_email),'customer_phone'=>(string)($old_uid?(get_user_meta($old_uid,'billing_phone',true)?:get_user_meta($old_uid,'phone',true)?:get_user_meta($old_uid,'billing_phone_number',true)):''),'ai_summary'=>$ai_summary,'agent_name'=>$agent_id&&get_userdata($agent_id)?get_userdata($agent_id)->display_name:'Unassigned','assigned_agent_id'=>$agent_id,'agent_id'=>absint($ticket->agent_id??0),'assigned_to'=>absint($ticket->assigned_to??0),'updated_at'=>(string)$ticket->updated_at),'messages'=>$out,'handoff_brief'=>$handoff_brief,'activity'=>$activity,'can_handle'=>(bool)$can_handle,'can_claim'=>(bool)$can_claim,'sla'=>array('due_at'=>$due,'remaining_seconds'=>(int)($due_ts!==null?($due_ts-$now):0),'overdue'=>(bool)$overdue,'completed'=>(bool)$completed,'label'=>$completed?'SLA completed':($due?($overdue?'SLA overdue':'SLA due '.$due):'SLA not scheduled'),'detail'=>$completed?'Ticket is resolved or closed.':($due?'HCK ticket '.$ticket->ticket_number:'No HCK SLA deadline is recorded.'))));
    }

    /** Atomically claim an unassigned prior HCK ticket for the current agent. */
    /** Atomically claim an unassigned prior HCK ticket for the current agent. */
    public static function hck_previous_ticket_claim() {
        self::agent_guard();
        self::assert_queue_write_access('hck');
        global $wpdb;

        if (!function_exists('hck_get_ticket') || !function_exists('hck_commit_agent_assignment')) {
            wp_send_json_error(array('message' => 'HCK ticket assignment is unavailable.'), 503);
        }

        $hc_id = absint($_POST['current_hc_ticket_id'] ?? 0);
        $hck_id = absint($_POST['ticket_id'] ?? 0);
        $current_table = $wpdb->prefix . 'hc_ai_escalations';
        $current = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$current_table} WHERE id=%d", $hc_id));
        if (!$current) {
            wp_send_json_error(array('message' => 'The source HelpCenter conversation could not be found.'), 404);
        }

        $uid = get_current_user_id();
        $owns_context = (int) $current->assigned_agent_id === $uid
            || ((string) $current->status === 'closed' && (int) $current->closed_by_agent_id === $uid);
        $has_agent_read_access = current_user_can('hc_manage_ai_escalations')
            || current_user_can('hck_view_tickets')
            || self::supervisor();
        if (!$owns_context && !$has_agent_read_access) {
            wp_send_json_error(array('message' => 'You do not have permission to view this customer history.'), 403);
        }

        $ticket = hck_get_ticket($hck_id);
        if (!$ticket || !empty($ticket->merged_into)) {
            wp_send_json_error(array('message' => 'Previous ticket not found.'), 404);
        }

        $current_uid = (int) $current->user_id;
        $old_uid = function_exists('hck_get_ticket_user_id')
            ? hck_get_ticket_user_id($ticket)
            : (int) ($ticket->user_id ?? 0);
        $current_email = strtolower(trim((string) $current->visitor_email));
        $old_email = strtolower(trim((string) ($ticket->customer_email ?? '')));
        $same_customer = ($current_uid > 0 && $old_uid === $current_uid)
            || ($current_email !== '' && $old_email !== '' && hash_equals($current_email, $old_email));
        if (!$same_customer) {
            wp_send_json_error(array('message' => 'This ticket does not belong to the current customer.'), 403);
        }

        if (!in_array((string) $ticket->status, array('open', 'in_progress', 'awaiting_reply'), true)) {
            wp_send_json_error(array('message' => 'Only an open ticket can be taken.'), 409);
        }

        // A prior ticket must still be unassigned. The common writer repeats
        // this check after taking the row lock to close the read/claim race.
        if ((int) hck_get_ticket_agent_id($ticket) !== 0
            || absint($ticket->agent_id ?? 0) !== 0
            || absint($ticket->assigned_to ?? 0) !== 0) {
            wp_send_json_error(array('message' => 'Another agent may have taken this ticket. Refresh the ticket list and try again.'), 409);
        }

        // Reuse the central transaction so ticket ownership, audit history and
        // assignment notification intents cannot drift apart. Self-claim does
        // not send a redundant assignment notification back to the same agent.
        $result = hck_commit_agent_assignment($hck_id, $uid, $uid, false, false, true, false);
        if (!is_array($result) || ($result['status'] ?? '') !== 'updated') {
            $message = is_array($result) && !empty($result['message'])
                ? (string) $result['message']
                : 'The ticket could not be assigned. Refresh and try again.';
            $status_code = is_array($result)
                ? max(400, min(599, (int) ($result['http_status'] ?? 409)))
                : 503;
            wp_send_json_error(array('message' => $message), $status_code);
        }

        wp_send_json_success(array('message' => 'Ticket assigned to you.'));
    }

    /** Private CRM workspace tables. These are intentionally separate from customer-visible chat/ticket messages. */
    private static function workspace_table_names() {
        global $wpdb;
        return array(
            'meta' => $wpdb->prefix . 'hc_agent_ticket_meta',
            'notes' => $wpdb->prefix . 'hc_agent_workspace_notes',
            'sides' => $wpdb->prefix . 'hc_agent_side_conversations',
            'side_messages' => $wpdb->prefix . 'hc_agent_side_messages',
        );
    }

    public static function ensure_workspace_tables() {
        if (get_option('hc_agent_workspace_schema_v3') === '1') return;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        global $wpdb;
        $t = self::workspace_table_names();
        $charset = $wpdb->get_charset_collate();
        $sql = array();
        $sql[] = "CREATE TABLE {$t['meta']} (
            ticket_id bigint(20) unsigned NOT NULL,
            sub_status varchar(80) NOT NULL DEFAULT '',
            tags longtext NULL,
            updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (ticket_id),
            KEY updated_at (updated_at)
        ) {$charset};";
        $sql[] = "CREATE TABLE {$t['notes']} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            ticket_id bigint(20) unsigned NOT NULL,
            author_id bigint(20) unsigned NOT NULL DEFAULT 0,
            author_name varchar(190) NOT NULL DEFAULT '',
            message_id bigint(20) unsigned NOT NULL DEFAULT 0,
            note longtext NOT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NULL,
            updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
            is_deleted tinyint(1) NOT NULL DEFAULT 0,
            deleted_at datetime NULL,
            deleted_by bigint(20) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            KEY ticket_id (ticket_id),
            KEY author_id (author_id),
            KEY message_id (message_id)
        ) {$charset};";
        $sql[] = "CREATE TABLE {$t['sides']} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            ticket_id bigint(20) unsigned NOT NULL,
            created_by bigint(20) unsigned NOT NULL DEFAULT 0,
            created_by_name varchar(190) NOT NULL DEFAULT '',
            recipient_id bigint(20) unsigned NOT NULL DEFAULT 0,
            recipient_name varchar(190) NOT NULL DEFAULT '',
            subject varchar(190) NOT NULL DEFAULT '',
            status varchar(20) NOT NULL DEFAULT 'open',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY ticket_id (ticket_id),
            KEY created_by (created_by),
            KEY recipient_id (recipient_id)
        ) {$charset};";
        $sql[] = "CREATE TABLE {$t['side_messages']} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            side_id bigint(20) unsigned NOT NULL,
            author_id bigint(20) unsigned NOT NULL DEFAULT 0,
            author_name varchar(190) NOT NULL DEFAULT '',
            content longtext NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY side_id (side_id),
            KEY author_id (author_id)
        ) {$charset};";
        foreach ($sql as $statement) dbDelta($statement);
        $tables_ok = true;
        foreach ($t as $table_name) {
            $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table_name)));
            if ($found !== $table_name) { $tables_ok = false; break; }
        }
        if ($tables_ok) { update_option('hc_agent_workspace_schema_v1', '1', false); update_option('hc_agent_workspace_schema_v2', '1', false); update_option('hc_agent_workspace_schema_v3', '1', false); }
        else error_log('[HelpCenter Agent] CRM workspace table creation did not complete. init will retry on the next request. DB error: ' . $wpdb->last_error);
    }

    private static function workspace_can_access_side($side) {
        $uid = get_current_user_id();
        return $side && ((int)$side->created_by === $uid || (int)$side->recipient_id === $uid || current_user_can('manage_options'));
    }

    private static function workspace_transaction_storage_ready($tables, $require_realtime = false) {
        global $wpdb;
        foreach (array_unique((array)$tables) as $table_name) {
            if (!is_string($table_name) || $table_name === '') return false;
            $wpdb->last_error = '';
            $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $table_name));
            if (!empty($wpdb->last_error) || !$status
                || strtolower((string)($status->Engine ?? '')) !== 'innodb') {
                return false;
            }
        }
        if (!$require_realtime) return true;
        return class_exists('HC_Realtime')
            && method_exists('HC_Realtime','outbox_storage_ready')
            && method_exists('HC_Realtime','enqueue_ticket_event')
            && method_exists('HC_Realtime','schedule_outbox_flush')
            && HC_Realtime::outbox_storage_ready();
    }

    public static function workspace_data() {
        self::agent_guard();
        global $wpdb;
        $ticket_id = absint($_POST['ticket_id'] ?? 0);
        self::access_ticket_for_note($ticket_id);
        $t = self::workspace_table_names();
        $uid = get_current_user_id();
        $notes = $wpdb->get_results($wpdb->prepare("SELECT id,author_id,author_name,note,created_at,updated_at,updated_by,is_deleted,deleted_at,deleted_by FROM {$t['notes']} WHERE ticket_id=%d ORDER BY id DESC LIMIT 100", $ticket_id), ARRAY_A);
        foreach ((array)$notes as &$note_row) {
            $note_row['can_edit'] = empty($note_row['is_deleted']) && ((int)$note_row['author_id'] === $uid || self::workspace_note_supervisor());
            $editor = !empty($note_row['updated_by']) ? get_userdata((int)$note_row['updated_by']) : false;
            $deleter = !empty($note_row['deleted_by']) ? get_userdata((int)$note_row['deleted_by']) : false;
            $note_row['updated_by_name'] = $editor ? ($editor->display_name ?: $editor->user_login) : '';
            $note_row['deleted_by_name'] = $deleter ? ($deleter->display_name ?: $deleter->user_login) : '';
        }
        unset($note_row);
        $sides = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['sides']} WHERE ticket_id=%d AND (created_by=%d OR recipient_id=%d) ORDER BY updated_at DESC LIMIT 100", $ticket_id, $uid, $uid), ARRAY_A);
        $meta = $wpdb->get_row($wpdb->prepare("SELECT sub_status,tags,updated_by,updated_at FROM {$t['meta']} WHERE ticket_id=%d", $ticket_id), ARRAY_A);
        $tags = array();
        if (!empty($meta['tags'])) { $decoded = json_decode($meta['tags'], true); if (is_array($decoded)) { foreach ($decoded as $tag) { if (!is_scalar($tag)) continue; $tag = sanitize_text_field((string)$tag); if ($tag !== '') $tags[] = $tag; } } }
        wp_send_json_success(array('notes'=>array_reverse((array)$notes),'side_conversations'=>(array)$sides,'meta'=>array('sub_status'=>$meta['sub_status']??'','tags'=>$tags)));
    }

    public static function workspace_note() {
        self::agent_guard();
        self::assert_queue_write_access('helpcenter'); global $wpdb;
        list($ticket_table, $message_table) = self::tables();
        $ticket_id=absint($_POST['ticket_id']??0);
        $ticket=self::access_ticket_for_note($ticket_id);
        if(in_array($ticket->status,array('closed','archived','converted'),true)) wp_send_json_error(array('message'=>'This ticket is closed or converted and cannot accept a new internal note.'),409);
        if(!class_exists('HC_Live_Support')) wp_send_json_error(array('message'=>'The HelpCenter message service is unavailable.'),503);
        $note=trim(sanitize_textarea_field(wp_unslash($_POST['note']??'')));
        if($note===''||mb_strlen($note)>5000) wp_send_json_error(array('message'=>'Enter an internal note up to 5,000 characters.'),400);
        $u=wp_get_current_user(); $t=self::workspace_table_names(); $now=current_time('mysql'); $uid=(int)$u->ID; $supervisor=self::workspace_note_supervisor();
        if (!self::workspace_transaction_storage_ready(array($ticket_table,$message_table,$t['notes']),true)) {
            wp_send_json_error(array('message'=>'Private notes are unavailable because ticket, note, transcript or realtime storage is not transaction-ready. No note was saved.'),503);
        }
        if($wpdb->query('START TRANSACTION')===false) wp_send_json_error(array('message'=>'Private note could not be started safely. Please retry.'),500);
        $locked_ticket=$wpdb->get_row($wpdb->prepare(
            "SELECT id,conversation_id,assigned_agent_id,status FROM {$ticket_table} WHERE id=%d FOR UPDATE",
            $ticket_id
        ));
        if(!$locked_ticket || ((int)$locked_ticket->assigned_agent_id!==$uid && !$supervisor) || in_array((string)$locked_ticket->status,array('closed','archived','converted'),true)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'This ticket is no longer assigned to you or is no longer editable. Refresh the workspace.'),409);
        }
        $ok=$wpdb->insert($t['notes'],array(
            'ticket_id'=>$ticket_id,'author_id'=>$uid,'author_name'=>$u->display_name?:$u->user_login,
            'note'=>$note,'created_at'=>$now
        ),array('%d','%d','%s','%s','%s'));
        if(!$ok) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Internal note could not be saved.'),500);
        }
        $note_id=(int)$wpdb->insert_id;
        // Store the same private note in the ticket transcript as an
        // internal_note row. Customer-facing transcript queries explicitly
        // exclude this sender type; authorized agents see it with the chat.
        $was_duplicate=false;
        $message_id=HC_Live_Support::insert_message(
            $ticket_id,(int)$locked_ticket->conversation_id,'internal_note',$uid,
            $u->display_name?:$u->user_login,$note,'',$was_duplicate,'not_required',false,false
        );
        if(!$message_id) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The private note was not added to the conversation. Nothing was saved; please retry.'),500);
        }
        $message_row=$wpdb->get_row($wpdb->prepare(
            "SELECT id,ticket_sequence FROM {$message_table} WHERE id=%d AND ticket_id=%d",
            $message_id,$ticket_id
        ));
        if(!$message_row) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The private note could not be verified in the conversation. Nothing was saved; please retry.'),500);
        }
        $linked_note=$wpdb->update($t['notes'],array('message_id'=>(int)$message_row->id),array('id'=>$note_id,'ticket_id'=>$ticket_id),array('%d'),array('%d','%d'));
        if($linked_note===false || $linked_note===0) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The private note could not be linked to its conversation entry. Nothing was saved; please retry.'),500);
        }
        // Private-note changes invalidate the workspace without publishing a
        // message event or message ID to the visitor-facing realtime channel.
        if (!HC_Realtime::enqueue_ticket_event($ticket_id,'ticket.updated',0)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The private-note update event could not be saved. No note was committed.'),503);
        }
        if($wpdb->query('COMMIT')===false) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Private note could not be committed. Please retry.'),500);
        }
        HC_Realtime::schedule_outbox_flush();
        wp_send_json_success(array(
            'id'=>$note_id,'author_name'=>$u->display_name?:$u->user_login,'note'=>$note,
            'created_at'=>$now,'message'=>'Private note saved for support agents.',
            'message_data'=>array(
                'id'=>(int)$message_id,'ticket_sequence'=>(int)$message_row->ticket_sequence,
                'client_message_id'=>'','message_key'=>'ticket:'.(int)$message_id,
                'source_type'=>'ticket','sender_type'=>'internal_note',
                'sender_name'=>$u->display_name?:$u->user_login,'sender_user_id'=>$uid,
                'content'=>$note,'created_at'=>$now,'is_internal_note'=>true
            )
        ));
    }

    /** Resolve the transcript copy for notes created before the message_id link was added. */
    private static function workspace_note_message_id($row, $ticket_id) {
        $message_id=absint($row->message_id??0);
        if($message_id) return $message_id;
        global $wpdb;
        $table=$wpdb->prefix.'hc_ai_escalation_messages';
        return absint($wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$table}
             WHERE ticket_id=%d AND sender_type='internal_note' AND sender_user_id=%d AND content=%s
               AND created_at BETWEEN DATE_SUB(%s, INTERVAL 2 SECOND) AND DATE_ADD(%s, INTERVAL 2 SECOND)
             ORDER BY (created_at=%s) DESC,ABS(TIMESTAMPDIFF(SECOND,created_at,%s)) ASC,id DESC LIMIT 1 FOR UPDATE",
            (int)$ticket_id,(int)$row->author_id,(string)$row->note,
            (string)$row->created_at,(string)$row->created_at,(string)$row->created_at,(string)$row->created_at
        )));
    }

    public static function workspace_note_edit() {
        self::agent_guard();
        self::assert_queue_write_access('helpcenter'); global $wpdb;
        $ticket_id=absint($_POST['ticket_id']??0);
        self::access_ticket_for_note($ticket_id);
        $note_id=absint($_POST['note_id']??0);
        $note=trim(sanitize_textarea_field(wp_unslash($_POST['note']??'')));
        if(!$note_id||$note===''||mb_strlen($note)>5000) wp_send_json_error(array('message'=>'Enter a private note up to 5,000 characters.'),400);
        $t=self::workspace_table_names(); $uid=get_current_user_id(); $supervisor=self::workspace_note_supervisor();
        $ticket_table=$wpdb->prefix.'hc_ai_escalations';
        $message_table=$wpdb->prefix.'hc_ai_escalation_messages';
        if (!self::workspace_transaction_storage_ready(array($ticket_table,$message_table,$t['notes']),true)) {
            wp_send_json_error(array('message'=>'Private note updates are unavailable because ticket, note, transcript or realtime storage is not transaction-ready. No change was made.'),503);
        }
        if($wpdb->query('START TRANSACTION')===false) wp_send_json_error(array('message'=>'Private note update could not be started safely. Please retry.'),500);
        $locked_ticket=$wpdb->get_row($wpdb->prepare(
            "SELECT id,assigned_agent_id,status,closed_by_agent_id FROM {$wpdb->prefix}hc_ai_escalations WHERE id=%d FOR UPDATE",
            $ticket_id
        ));
        $can_access=$locked_ticket&&($supervisor||(int)$locked_ticket->assigned_agent_id===$uid||((string)$locked_ticket->status==='closed'&&(int)$locked_ticket->closed_by_agent_id===$uid));
        if(!$can_access) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'You no longer have access to this ticket. Refresh the workspace.'),403);
        }
        $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['notes']} WHERE id=%d AND ticket_id=%d FOR UPDATE",$note_id,$ticket_id));
        if(!$row||!empty($row->is_deleted)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'This private note is no longer available.'),404);
        }
        if((int)$row->author_id!==$uid&&!$supervisor) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Only the note author or a supervisor can edit this note.'),403);
        }
        $now=current_time('mysql');
        $message_id=self::workspace_note_message_id($row,$ticket_id);
        if($message_id) {
            $message_table=$wpdb->prefix.'hc_ai_escalation_messages';
            $message_exists=$wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$message_table} WHERE id=%d AND ticket_id=%d AND sender_type='internal_note' FOR UPDATE",
                $message_id,$ticket_id
            ));
            if(!$message_exists) {
                $wpdb->query('ROLLBACK');
                wp_send_json_error(array('message'=>'The private note transcript entry is unavailable. No changes were saved; refresh and retry.'),409);
            }
            $message_updated=$wpdb->update($message_table,array('content'=>$note),array('id'=>$message_id,'ticket_id'=>$ticket_id,'sender_type'=>'internal_note'),array('%s'),array('%d','%d','%s'));
            if($message_updated===false) {
                $wpdb->query('ROLLBACK');
                wp_send_json_error(array('message'=>'The conversation copy of this private note could not be updated.'),500);
            }
        }
        $note_changes=array('note'=>$note,'updated_at'=>$now,'updated_by'=>$uid);
        $note_formats=array('%s','%s','%d');
        if($message_id && empty($row->message_id)) { $note_changes['message_id']=$message_id; $note_formats[]='%d'; }
        $ok=$wpdb->update($t['notes'],$note_changes,array('id'=>$note_id,'ticket_id'=>$ticket_id),$note_formats,array('%d','%d'));
        if($ok===false) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The private note could not be updated.'),500);
        }
        if (!HC_Realtime::enqueue_ticket_event($ticket_id,'ticket.updated',0)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The private-note update event could not be saved. No change was committed.'),503);
        }
        if($wpdb->query('COMMIT')===false) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The private note update could not be committed. Please retry.'),500);
        }
        HC_Realtime::schedule_outbox_flush();
        $user=wp_get_current_user();
        wp_send_json_success(array('message'=>'Private note updated.','note'=>array(
            'id'=>$note_id,'note'=>$note,'message_id'=>$message_id,'updated_at'=>$now,'updated_by_name'=>$user->display_name?:$user->user_login
        )));
    }

    public static function workspace_note_delete() {
        self::agent_guard();
        self::assert_queue_write_access('helpcenter'); global $wpdb;
        $ticket_id=absint($_POST['ticket_id']??0);
        self::access_ticket_for_note($ticket_id);
        $note_id=absint($_POST['note_id']??0);
        if(!$note_id) wp_send_json_error(array('message'=>'Invalid private note.'),400);
        $t=self::workspace_table_names(); $uid=get_current_user_id(); $supervisor=self::workspace_note_supervisor();
        $ticket_table=$wpdb->prefix.'hc_ai_escalations';
        $message_table=$wpdb->prefix.'hc_ai_escalation_messages';
        if (!self::workspace_transaction_storage_ready(array($ticket_table,$message_table,$t['notes']),true)) {
            wp_send_json_error(array('message'=>'Private note deletion is unavailable because ticket, note, transcript or realtime storage is not transaction-ready. No change was made.'),503);
        }
        if($wpdb->query('START TRANSACTION')===false) wp_send_json_error(array('message'=>'Private note deletion could not be started safely. Please retry.'),500);
        $locked_ticket=$wpdb->get_row($wpdb->prepare(
            "SELECT id,assigned_agent_id,status,closed_by_agent_id FROM {$wpdb->prefix}hc_ai_escalations WHERE id=%d FOR UPDATE",
            $ticket_id
        ));
        $can_access=$locked_ticket&&($supervisor||(int)$locked_ticket->assigned_agent_id===$uid||((string)$locked_ticket->status==='closed'&&(int)$locked_ticket->closed_by_agent_id===$uid));
        if(!$can_access) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'You no longer have access to this ticket. Refresh the workspace.'),403);
        }
        $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['notes']} WHERE id=%d AND ticket_id=%d FOR UPDATE",$note_id,$ticket_id));
        if(!$row||!empty($row->is_deleted)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'This private note is already deleted or unavailable.'),404);
        }
        if((int)$row->author_id!==$uid&&!$supervisor) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Only the note author or a supervisor can delete this note.'),403);
        }
        $now=current_time('mysql');
        $message_id=self::workspace_note_message_id($row,$ticket_id);
        if($message_id) {
            $message_table=$wpdb->prefix.'hc_ai_escalation_messages';
            $message_exists=$wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$message_table} WHERE id=%d AND ticket_id=%d AND sender_type='internal_note' FOR UPDATE",
                $message_id,$ticket_id
            ));
            if(!$message_exists) {
                $wpdb->query('ROLLBACK');
                wp_send_json_error(array('message'=>'The private note transcript entry is unavailable. No changes were saved; refresh and retry.'),409);
            }
            $message_updated=$wpdb->update($message_table,array('content'=>'This private note was deleted.'),array('id'=>$message_id,'ticket_id'=>$ticket_id,'sender_type'=>'internal_note'),array('%s'),array('%d','%d','%s'));
            if($message_updated===false) {
                $wpdb->query('ROLLBACK');
                wp_send_json_error(array('message'=>'The conversation copy of this private note could not be deleted.'),500);
            }
        }
        $delete_changes=array('note'=>'','is_deleted'=>1,'deleted_at'=>$now,'deleted_by'=>$uid);
        $delete_formats=array('%s','%d','%s','%d');
        if($message_id && empty($row->message_id)) { $delete_changes['message_id']=$message_id; $delete_formats[]='%d'; }
        $ok=$wpdb->update($t['notes'],$delete_changes,array('id'=>$note_id,'ticket_id'=>$ticket_id),$delete_formats,array('%d','%d'));
        if($ok===false) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The private note could not be deleted.'),500);
        }
        if (!HC_Realtime::enqueue_ticket_event($ticket_id,'ticket.updated',0)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The private-note update event could not be saved. No deletion was committed.'),503);
        }
        if($wpdb->query('COMMIT')===false) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The private note deletion could not be committed. Please retry.'),500);
        }
        HC_Realtime::schedule_outbox_flush();
        $user=wp_get_current_user();
        wp_send_json_success(array('message'=>'Private note deleted.','message_id'=>$message_id,'deleted_by_name'=>$user->display_name?:$user->user_login,'deleted_at'=>$now));
    }

    public static function workspace_side_create() {
        self::agent_guard();
        self::assert_queue_write_access('helpcenter'); global $wpdb;
        $ticket_id=absint($_POST['ticket_id']??0);
        $ticket=self::access_ticket($ticket_id);
        if(in_array($ticket->status,array('closed','archived','converted'),true)) wp_send_json_error(array('message'=>'Claim the ticket before starting a side conversation.'),409);
        $recipient_id=absint($_POST['recipient_id']??0);
        $recipient=get_userdata($recipient_id);
        if(!$recipient || $recipient_id===get_current_user_id() || !(in_array('hc_support_agent',(array)$recipient->roles,true) || user_can($recipient,'hc_agent_portal_access'))) {
            wp_send_json_error(array('message'=>'Choose another active HelpCenter support agent.'),400);
        }
        $subject=sanitize_text_field(wp_unslash($_POST['subject']??''));
        $message=trim(sanitize_textarea_field(wp_unslash($_POST['message']??'')));
        if($subject==='' || $message==='' || mb_strlen($subject)>180 || mb_strlen($message)>5000) {
            wp_send_json_error(array('message'=>'Enter a subject and a message (up to 5,000 characters).'),400);
        }
        $u=wp_get_current_user(); $t=self::workspace_table_names(); $now=current_time('mysql'); $uid=(int)$u->ID;
        if($wpdb->query('START TRANSACTION')===false) wp_send_json_error(array('message'=>'Side conversation could not be started safely. Please retry.'),500);
        $locked_ticket=$wpdb->get_row($wpdb->prepare(
            "SELECT id,assigned_agent_id,status FROM {$wpdb->prefix}hc_ai_escalations WHERE id=%d FOR UPDATE",
            $ticket_id
        ));
        if(!$locked_ticket || (int)$locked_ticket->assigned_agent_id!==$uid || in_array((string)$locked_ticket->status,array('closed','archived','converted'),true)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'This ticket changed ownership or was closed. Refresh the workspace before starting a side conversation.'),409);
        }
        $ok=$wpdb->insert($t['sides'],array(
            'ticket_id'=>$ticket_id,'created_by'=>$uid,'created_by_name'=>$u->display_name?:$u->user_login,
            'recipient_id'=>$recipient_id,'recipient_name'=>$recipient->display_name?:$recipient->user_login,
            'subject'=>$subject,'status'=>'open','created_at'=>$now,'updated_at'=>$now
        ),array('%d','%d','%s','%d','%s','%s','%s','%s','%s'));
        if(!$ok) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Side conversation could not be created.'),500);
        }
        $side_id=(int)$wpdb->insert_id;
        $first_message_ok=$wpdb->insert($t['side_messages'],array(
            'side_id'=>$side_id,'author_id'=>$uid,'author_name'=>$u->display_name?:$u->user_login,
            'content'=>$message,'created_at'=>$now
        ),array('%d','%d','%s','%s','%s'));
        if(!$first_message_ok) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The side conversation was not created because its first message could not be saved.'),500);
        }
        if($wpdb->query('COMMIT')===false) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The side conversation could not be committed. Please retry.'),500);
        }
        $url=add_query_arg(array('side_conversation'=>$side_id),home_url('/support-agent/'));
        $agent_name=(string)($u->display_name?:$u->user_login);
        $side_subject_template=(string)get_option('hc_escalation_side_start_subject','HelpCenter side conversation · Ticket #{ticket_id}');
        $side_body_template=(string)get_option('hc_escalation_side_start_body',"A private side conversation \"{side_subject}\" was started by {agent_name}.\n\nOpen the agent workspace: {side_url}");
        $side_subject=str_replace(array('{ticket_id}','{side_subject}','{agent_name}','{side_url}'),array((string)$ticket_id,$subject,$agent_name,$url),$side_subject_template);
        $side_body=str_replace(array('{ticket_id}','{side_subject}','{agent_name}','{side_url}'),array((string)$ticket_id,$subject,$agent_name,$url),$side_body_template);
        if(is_email($recipient->user_email)) wp_mail($recipient->user_email,$side_subject,$side_body);
        wp_send_json_success(array('id'=>$side_id,'subject'=>$subject,'recipient_name'=>$recipient->display_name?:$recipient->user_login,'message'=>'Private side conversation created.','url'=>$url));
    }

    public static function workspace_side_get() {
        self::agent_guard(); global $wpdb;
        $side_id = absint($_POST['side_id'] ?? 0); $t = self::workspace_table_names();
        $side = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['sides']} WHERE id=%d", $side_id));
        if (!self::workspace_can_access_side($side)) wp_send_json_error(array('message'=>'You are not a participant in this side conversation.'), 403);
        $messages = $wpdb->get_results($wpdb->prepare("SELECT id,author_id,author_name,content,created_at FROM {$t['side_messages']} WHERE side_id=%d ORDER BY id ASC LIMIT 300", $side_id), ARRAY_A);
        wp_send_json_success(array('side'=>array('id'=>(int)$side->id,'ticket_id'=>(int)$side->ticket_id,'subject'=>$side->subject,'created_by_name'=>$side->created_by_name,'recipient_name'=>$side->recipient_name,'status'=>$side->status),'messages'=>(array)$messages));
    }

    public static function workspace_side_reply() {
        self::agent_guard();
        self::assert_queue_write_access('helpcenter'); global $wpdb;
        $side_id=absint($_POST['side_id']??0);
        if(!$side_id) wp_send_json_error(array('message'=>'Invalid side conversation.'),400);
        $message=trim(sanitize_textarea_field(wp_unslash($_POST['message']??'')));
        if($message==='' || mb_strlen($message)>5000) wp_send_json_error(array('message'=>'Enter a message up to 5,000 characters.'),400);
        $t=self::workspace_table_names();
        if($wpdb->query('START TRANSACTION')===false) wp_send_json_error(array('message'=>'Side conversation reply could not be started safely. Please retry.'),500);
        $side=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['sides']} WHERE id=%d FOR UPDATE",$side_id));
        if(!self::workspace_can_access_side($side)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'You are not a participant in this side conversation.'),403);
        }
        if((string)$side->status!=='open') {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'This side conversation is closed.'),409);
        }
        $u=wp_get_current_user(); $now=current_time('mysql');
        $ok=$wpdb->insert($t['side_messages'],array(
            'side_id'=>$side_id,'author_id'=>$u->ID,'author_name'=>$u->display_name?:$u->user_login,
            'content'=>$message,'created_at'=>$now
        ),array('%d','%d','%s','%s','%s'));
        if(!$ok) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Side conversation reply could not be saved.'),500);
        }
        $updated=$wpdb->update($t['sides'],array('updated_at'=>$now),array('id'=>$side_id),array('%s'),array('%d'));
        if($updated===false) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Side conversation activity could not be updated. Please retry.'),500);
        }
        if($wpdb->query('COMMIT')===false) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Side conversation reply could not be committed. Please retry.'),500);
        }
        $other_id=(int)$side->created_by===(int)$u->ID?(int)$side->recipient_id:(int)$side->created_by;
        $other=get_userdata($other_id);
        if($other && is_email($other->user_email)) {
            $side_url=add_query_arg(array('side_conversation'=>$side_id),home_url('/support-agent/'));
            $agent_name=(string)($u->display_name?:$u->user_login);
            $subject_template=(string)get_option('hc_escalation_side_reply_subject','New reply · {side_subject}');
            $body_template=(string)get_option('hc_escalation_side_reply_body',"{agent_name} replied to side conversation \"{side_subject}\" for ticket #{ticket_id}.\n\nOpen the agent workspace: {side_url}");
            $tags=array('{ticket_id}'=>(string)(int)$side->ticket_id,'{side_subject}'=>(string)$side->subject,'{agent_name}'=>$agent_name,'{side_url}'=>$side_url);
            $mail_subject=str_replace(array_keys($tags),array_values($tags),$subject_template);
            $mail_body=str_replace(array_keys($tags),array_values($tags),$body_template);
            wp_mail($other->user_email,$mail_subject,$mail_body);
        }
        wp_send_json_success(array('message'=>'Reply added to private side conversation.'));
    }

    public static function workspace_update() {
        self::agent_guard();
        self::assert_queue_write_access('helpcenter'); global $wpdb;
        $ticket_id=absint($_POST['ticket_id']??0);
        $ticket=self::access_ticket($ticket_id);
        if(in_array($ticket->status,array('closed','archived','converted'),true)) wp_send_json_error(array('message'=>$ticket->status==='converted'?'This conversation has been converted. Edit its linked HCK ticket instead.':'Claim the ticket before editing its details.'),409);
        $table=$wpdb->prefix.'hc_ai_escalations';
        $t=self::workspace_table_names();
        $u=wp_get_current_user(); $now=current_time('mysql');
        $priority=sanitize_key($_POST['priority']??'');
        if($priority!==''&&!in_array($priority,array('low','normal','high','urgent'),true)) wp_send_json_error(array('message'=>'Invalid priority.'),400);
        $ticket_status=sanitize_key($_POST['ticket_status']??'');
        if($ticket_status!==''&&!in_array($ticket_status,array('active','waiting_customer'),true)) wp_send_json_error(array('message'=>'Invalid status transition. Use Resolve to close a ticket.'),400);
        $changes=array(); $formats=array();
        if($priority!=='') { $changes['priority']=$priority; $formats[]='%s'; }
        if($ticket_status!=='') { $changes['status']=$ticket_status; $formats[]='%s'; $changes['last_activity']=$now; $formats[]='%s'; }
        $customer_name=isset($_POST['customer_name'])?sanitize_text_field(wp_unslash($_POST['customer_name'])):null;
        $customer_email=isset($_POST['customer_email'])?sanitize_email(wp_unslash($_POST['customer_email'])):null;
        if($customer_name!==null) { if($customer_name===''||mb_strlen($customer_name)>190) wp_send_json_error(array('message'=>'Enter a valid customer name.'),400); $changes['visitor_name']=$customer_name; $formats[]='%s'; }
        if($customer_email!==null) { if(!is_email($customer_email)) wp_send_json_error(array('message'=>'Enter a valid customer email address.'),400); $changes['visitor_email']=$customer_email; $formats[]='%s'; }

        $sub=isset($_POST['sub_status'])?sanitize_text_field(wp_unslash($_POST['sub_status'])):null;
        $tags=null;
        if(isset($_POST['tags'])) {
            $raw=wp_unslash($_POST['tags']); if(is_string($raw)) $raw=json_decode($raw,true);
            if(!is_array($raw)) $raw=array();
            $tags=array();
            foreach($raw as $tag) {
                if(!is_scalar($tag)) continue;
                $tag=sanitize_text_field((string)$tag); $tag=mb_substr(trim($tag),0,40);
                if($tag!==''&&!in_array($tag,$tags,true)) $tags[]=$tag;
            }
            $tags=array_slice($tags,0,12);
        }

        $uid=get_current_user_id();
        $workspace_transaction_tables = array($table);
        if ($sub !== null || $tags !== null) $workspace_transaction_tables[] = $t['meta'];
        if (!self::workspace_transaction_storage_ready($workspace_transaction_tables,true)) {
            wp_send_json_error(array('message'=>'Customer details are unavailable because ticket, metadata or realtime storage is not transaction-ready. No change was made.'),503);
        }
        if($wpdb->query('START TRANSACTION')===false) wp_send_json_error(array('message'=>'Ticket update could not be started safely. Please retry.'),500);
        $locked_ticket=$wpdb->get_row($wpdb->prepare(
            "SELECT id,assigned_agent_id,status,priority FROM {$table} WHERE id=%d FOR UPDATE",
            $ticket_id
        ));
        if(!$locked_ticket || (int)$locked_ticket->assigned_agent_id!==$uid || in_array((string)$locked_ticket->status,array('closed','archived','converted'),true)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'This ticket is no longer assigned to you or is no longer editable. Refresh the workspace.'),409);
        }
        if($changes) {
            $ok=$wpdb->update($table,$changes,array('id'=>$ticket_id,'assigned_agent_id'=>$uid,'status'=>(string)$locked_ticket->status),$formats,array('%d','%d','%s'));
            if($ok===false) {
                $wpdb->query('ROLLBACK');
                wp_send_json_error(array('message'=>'Ticket/customer fields could not be updated.'),500);
            }
        }
        if($sub!==null||$tags!==null) {
            $wpdb->last_error = '';
            $existing=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['meta']} WHERE ticket_id=%d FOR UPDATE",$ticket_id),ARRAY_A);
            if ($existing === false || !empty($wpdb->last_error)) {
                $wpdb->query('ROLLBACK');
                wp_send_json_error(array('message'=>'Existing ticket metadata could not be read safely. No customer details or tags were changed.'),503);
            }
            $old_tags=json_decode($existing['tags']??'[]',true); if(!is_array($old_tags)) $old_tags=array();
            $stored_tags=$tags!==null?$tags:$old_tags;
            $values=array(
                'ticket_id'=>$ticket_id,
                'sub_status'=>$sub!==null?mb_substr($sub,0,80):($existing['sub_status']??''),
                'tags'=>wp_json_encode($stored_tags),
                'updated_by'=>$u->ID,
                'updated_at'=>$now
            );
            $ok=$wpdb->replace($t['meta'],$values,array('%d','%s','%s','%d','%s'));
            if($ok===false||$ok===0) {
                $wpdb->query('ROLLBACK');
                wp_send_json_error(array('message'=>'Ticket metadata could not be saved.'),500);
            }
        }
        if (!HC_Realtime::enqueue_ticket_event($ticket_id,'ticket.updated',0)) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'The customer-detail update event could not be saved. No changes were committed.'),503);
        }
        if($wpdb->query('COMMIT')===false) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(array('message'=>'Ticket details could not be committed. Please retry.'),500);
        }
        HC_Realtime::schedule_outbox_flush();
        wp_send_json_success(array(
            'message'=>'Ticket details updated.',
            'priority'=>$priority ?: (string)$locked_ticket->priority,
            'ticket_status'=>$ticket_status ?: (string)$locked_ticket->status,
            'customer_name'=>$customer_name,'customer_email'=>$customer_email,'sub_status'=>$sub,'tags'=>$tags
        ));
    }


}
