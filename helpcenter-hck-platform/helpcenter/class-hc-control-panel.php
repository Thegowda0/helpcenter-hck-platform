<?php
/**
 * Server-rendered Control Panel account and role workflows.
 *
 * Every mutation is a nonce-protected admin-post request. One read-only,
 * team-scoped AJAX snapshot supports live directory presence and workload.
 */
if (!defined('ABSPATH')) exit;

final class HC_Control_Panel {
    public static function register() {
        add_action('admin_post_hc_cp_create_agent', array(__CLASS__, 'handle_create_agent'));
        add_action('admin_post_hc_cp_create_manager', array(__CLASS__, 'handle_create_manager'));
        add_action('admin_post_hc_cp_update_manager_profile', array(__CLASS__, 'handle_update_manager_profile'));
        add_action('admin_post_hc_cp_transfer_team_agents', array(__CLASS__, 'handle_transfer_team_agents'));
        add_action('admin_post_hc_cp_delete_manager', array(__CLASS__, 'handle_delete_manager'));
        add_action('admin_post_hc_cp_team_capacity_save', array(__CLASS__, 'handle_team_capacity_save'));
        add_action('admin_post_hc_cp_change_staff_role', array(__CLASS__, 'handle_change_staff_role'));
        add_action('admin_post_hc_cp_assign_agent_manager', array(__CLASS__, 'handle_assign_agent_manager'));
        add_action('admin_post_hc_cp_agent_action', array(__CLASS__, 'handle_agent_action'));
        add_action('admin_post_hc_cp_settings_save', array(__CLASS__, 'handle_settings_save'));
        add_action('admin_post_hc_cp_announcement_action', array(__CLASS__, 'handle_announcement_action'));
        add_action('admin_post_hc_cp_bug_report_action', array(__CLASS__, 'handle_bug_report_action'));
        add_action('wp_ajax_hc_cp_agent_snapshot', array(__CLASS__, 'ajax_agent_directory_snapshot'));
    }

    private static function require_admin($nonce_action) {
        if (!is_user_logged_in() || !current_user_can('manage_options')) {
            wp_die(
                '<h1>Administrator access required</h1><p>Only a site administrator can manage support accounts and WordPress roles.</p>',
                'Administrator access required',
                array('response' => 403)
            );
        }
        check_admin_referer($nonce_action);
    }

    private static function set_flash($route, $type, $message) {
        $key = 'hc_cp_flash_' . get_current_user_id();
        set_transient($key, array(
            'route' => sanitize_key($route),
            'type' => $type === 'error' ? 'error' : 'success',
            'message' => sanitize_text_field($message),
        ), 3 * MINUTE_IN_SECONDS);
    }

    private static function redirect($route) {
        $route = trim((string) $route, '/');
        wp_safe_redirect(home_url('/control-panel/' . ($route !== '' ? $route . '/' : '')));
        exit;
    }

    private static function user_flash($route) {
        $key = 'hc_cp_flash_' . get_current_user_id();
        $flash = get_transient($key);
        if (!is_array($flash) || ($flash['route'] ?? '') !== sanitize_key($route)) return '';
        delete_transient($key);
        $type = ($flash['type'] ?? '') === 'error' ? 'error' : 'success';
        return '<div class="hcp-notice hcp-notice-' . esc_attr($type) . '" role="status">' . esc_html((string) ($flash['message'] ?? '')) . '</div>';
    }

    public static function handle_create_agent() {
        self::require_admin('hc_cp_create_agent');
        if (!class_exists('HC_Agent_Portal')) {
            self::set_flash('create-account', 'error', 'Support account services are unavailable. No account was created.');
            self::redirect('create-account');
        }

        $created = HC_Agent_Portal::create_support_agent_account($_POST, get_current_user_id());
        if (is_wp_error($created)) {
            self::set_flash('create-account', 'error', $created->get_error_message());
        } else {
            $message = !empty($created['email_sent'])
                ? 'Support agent created and login details sent to the work email.'
                : 'Support agent created, but the invitation email could not be sent. Check the site email configuration.';
            self::set_flash('create-account', 'success', $message);
        }
        self::redirect('create-account');
    }

    public static function handle_create_manager() {
        self::require_admin('hc_cp_create_manager');
        if (class_exists('HC_Agent_Portal')) HC_Agent_Portal::ensure_role();

        $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
        $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
        $login = sanitize_user(wp_unslash($_POST['login'] ?? ''));
        if (!$name || !is_email($email) || email_exists($email)) {
            self::set_flash('managers', 'error', 'Enter a manager name and a unique, valid work email.');
            self::redirect('teams-and-management/managers');
        }

        if (!$login) {
            $base = sanitize_user(strtolower(remove_accents(strstr($email, '@', true) ?: $name)), true);
            $base = trim(preg_replace('/[^a-z0-9._-]+/', '.', $base), '.-_');
            if (!$base) $base = 'manager';
            $login = $base;
            $suffix = 1;
            while (username_exists($login)) {
                $login = $base . '.' . $suffix;
                $suffix++;
            }
        }
        if (!validate_username($login) || username_exists($login)) {
            self::set_flash('managers', 'error', 'The login ID is invalid or already in use. Choose another login ID.');
            self::redirect('teams-and-management/managers');
        }

        if (!get_role('hc_support_manager')) {
            self::set_flash('managers', 'error', 'The HelpCenter Support Manager role is not available. No account was created.');
            self::redirect('teams-and-management/managers');
        }

        $user_id = wp_insert_user(array(
            'user_login' => $login,
            'user_email' => $email,
            'display_name' => $name,
            'user_pass' => wp_generate_password(32, true, true),
            'role' => 'hc_support_manager',
        ));
        if (is_wp_error($user_id)) {
            self::set_flash('managers', 'error', $user_id->get_error_message());
            self::redirect('teams-and-management/managers');
        }

        // Let WordPress send its normal one-time account setup link; no password
        // is displayed in a URL or copied into the administrator's browser.
        if (function_exists('wp_new_user_notification')) {
            wp_new_user_notification($user_id, null, 'user');
        }
        self::set_flash('managers', 'success', 'Support manager account created. WordPress account setup email has been triggered.');
        self::redirect('teams-and-management/managers');
    }

    public static function handle_change_staff_role() {
        self::require_admin('hc_cp_change_staff_role');
        if (!class_exists('HC_Agent_Team_Management')) {
            self::set_flash('users-and-roles', 'error', 'Team management services are unavailable. The role was not changed.');
            self::redirect('users-and-roles');
        }

        $user_id = absint($_POST['user_id'] ?? 0);
        $target_role = sanitize_key(wp_unslash($_POST['target_role'] ?? ''));
        $manager_id = absint($_POST['replacement_manager_id'] ?? 0);
        $result = HC_Agent_Team_Management::change_support_role(
            $user_id,
            $target_role,
            $manager_id,
            get_current_user_id()
        );
        if (is_wp_error($result)) {
            self::set_flash('users-and-roles', 'error', $result->get_error_message());
        } else {
            self::set_flash('users-and-roles', 'success', $target_role === 'manager'
                ? 'The support agent has been promoted to Support Manager.'
                : 'The Support Manager is now a Support Agent. Their direct reports were transferred to the selected replacement manager.');
        }
        self::redirect('users-and-roles');
    }

    private static function agent_directory_scope() {
        if (current_user_can('manage_options')) return null;
        $viewer = wp_get_current_user();
        if (!$viewer || !in_array('hc_support_manager', (array) $viewer->roles, true) || !class_exists('HC_Agent_Team_Management')) {
            return array();
        }
        $team = HC_Agent_Team_Management::agents_for_manager((int) $viewer->ID);
        return array_values(array_unique(array_filter(array_map('absint', wp_list_pluck((array) $team, 'ID')))));
    }

    private static function can_manage_directory_agent($agent_id, $task) {
        if (current_user_can('manage_options')) return true;
        $viewer = wp_get_current_user();
        if (!$viewer || !in_array('hc_support_manager', (array) $viewer->roles, true)) return false;
        if (!in_array($task, array('availability', 'capacity', 'hck_capacity', 'reset_capacity', 'reset_hck_capacity', 'queue'), true)) return false;
        $scope = self::agent_directory_scope();
        return is_array($scope) && in_array(absint($agent_id), $scope, true);
    }

    public static function handle_assign_agent_manager() {
        self::require_admin('hc_cp_assign_agent_manager');
        $agent_id = absint($_POST['agent_id'] ?? 0);
        $manager_id = absint($_POST['manager_id'] ?? 0);
        if (!$agent_id || !$manager_id || !class_exists('HC_Agent_Team_Management')) {
            self::set_flash('agent-directory', 'error', 'Choose a support agent and an active manager.');
            self::redirect('agent-directory/' . $agent_id);
        }
        $user = get_userdata($agent_id);
        if (!$user || !in_array('hc_support_agent', (array) $user->roles, true)) {
            self::set_flash('agent-directory', 'error', 'Only Support Agent accounts can be assigned to a manager here.');
            self::redirect('agent-directory/' . $agent_id);
        }
        $assigned = HC_Agent_Team_Management::assign_agent($agent_id, $manager_id, get_current_user_id());
        if (is_wp_error($assigned)) {
            self::set_flash('agent-directory', 'error', $assigned->get_error_message());
        } else {
            self::set_flash('agent-directory', 'success', 'Agent manager assignment updated. Existing ticket and conversation ownership was not changed.');
        }
        self::redirect('agent-directory/' . $agent_id);
    }



    public static function handle_update_manager_profile() {
        self::require_admin('hc_cp_update_manager_profile');
        $manager_id = absint($_POST['manager_id'] ?? 0);
        $manager = $manager_id ? get_userdata($manager_id) : false;
        if (!$manager || !in_array('hc_support_manager', (array) $manager->roles, true)) {
            self::set_flash('managers', 'error', 'Only an existing Support Manager profile can be edited here. Administrator fallback accounts are managed through WordPress Users.');
            self::redirect($manager_id ? 'teams-and-management/managers/' . $manager_id : 'teams-and-management/managers');
        }

        $name = isset($_POST['display_name']) && !is_array($_POST['display_name'])
            ? sanitize_text_field(wp_unslash($_POST['display_name'])) : '';
        $email = isset($_POST['user_email']) && !is_array($_POST['user_email'])
            ? sanitize_email(wp_unslash($_POST['user_email'])) : '';
        if ($name === '' || strlen($name) > 120 || strlen($email) > 100 || !is_email($email)) {
            self::set_flash('managers', 'error', 'Enter a manager name up to 120 characters and a valid work email address. No profile details were changed.');
            self::redirect('teams-and-management/managers/' . $manager_id);
        }

        $email_owner = email_exists($email);
        if ($email_owner && (int) $email_owner !== $manager_id) {
            self::set_flash('managers', 'error', 'That work email address is already assigned to another WordPress account. No profile details were changed.');
            self::redirect('teams-and-management/managers/' . $manager_id);
        }

        $old_name = (string) $manager->display_name;
        $old_email = (string) $manager->user_email;
        $updated = wp_update_user(array(
            'ID' => $manager_id,
            'display_name' => $name,
            'user_email' => $email,
        ));
        if (is_wp_error($updated) || (int) $updated !== $manager_id) {
            $message = is_wp_error($updated) ? $updated->get_error_message() : 'WordPress did not confirm the manager profile update.';
            self::set_flash('managers', 'error', $message . ' The profile was not marked as saved.');
            self::redirect('teams-and-management/managers/' . $manager_id);
        }

        $verified = get_userdata($manager_id);
        if (!$verified
            || (string) $verified->display_name !== $name
            || strcasecmp((string) $verified->user_email, $email) !== 0) {
            $rollback = wp_update_user(array(
                'ID' => $manager_id,
                'display_name' => $old_name,
                'user_email' => $old_email,
            ));
            if (is_wp_error($rollback) || (int) $rollback !== $manager_id) {
                error_log('[Control Panel] Manager profile verification failed and the previous profile values could not be restored for user ' . $manager_id . '.');
            }
            self::set_flash('managers', 'error', 'The updated manager details could not be verified. The previous values were restored where WordPress allowed it.');
            self::redirect('teams-and-management/managers/' . $manager_id);
        }

        global $wpdb;
        $audit_table = $wpdb->prefix . 'hc_agent_team_audit';
        $audit_saved = $wpdb->insert($audit_table, array(
            'actor_id' => get_current_user_id(),
            'subject_id' => $manager_id,
            'action_key' => 'manager_profile_updated',
            'old_value' => wp_json_encode(array('display_name'=>$old_name,'user_email'=>$old_email)),
            'new_value' => wp_json_encode(array('display_name'=>$name,'user_email'=>$email)),
            'created_at' => current_time('mysql'),
        ), array('%d','%d','%s','%s','%s','%s'));
        if ($audit_saved === false) {
            error_log('[Control Panel] Manager profile updated but its team audit record could not be written for user ' . $manager_id . ': ' . $wpdb->last_error);
        }

        self::set_flash('managers', 'success', 'Manager name and work email were updated and verified. The WordPress login ID and support role were unchanged.');
        self::redirect('teams-and-management/managers/' . $manager_id);
    }

    public static function handle_transfer_team_agents() {
        self::require_admin('hc_cp_transfer_team_agents');
        if (!class_exists('HC_Agent_Team_Management')) {
            self::set_flash('managers', 'error', 'Team management services are unavailable. No agents were moved.');
            self::redirect('teams-and-management/managers');
        }
        $agent_ids = isset($_POST['agent_ids']) ? (array) wp_unslash($_POST['agent_ids']) : array();
        $manager_id = absint($_POST['manager_id'] ?? 0);
        $source_manager_id = absint($_POST['source_manager_id'] ?? 0);
        $result = HC_Agent_Team_Management::transfer_agents_to_manager($agent_ids, $manager_id, get_current_user_id());
        if (is_wp_error($result)) {
            self::set_flash('managers', 'error', $result->get_error_message());
        } else {
            $moved = absint($result['moved'] ?? 0);
            self::set_flash('managers', 'success', sprintf(
                '%d Support Agent account(s) moved. Existing HelpCenter conversations and HCK Tickets were not reassigned.',
                $moved
            ));
        }
        self::redirect($source_manager_id
            ? 'teams-and-management/managers/' . $source_manager_id
            : 'teams-and-management/managers');
    }

    public static function handle_delete_manager() {
        self::require_admin('hc_cp_delete_manager');
        $manager_id = absint($_POST['manager_id'] ?? 0);
        $result = class_exists('HC_Agent_Team_Management')
            ? HC_Agent_Team_Management::delete_manager_account($manager_id, get_current_user_id())
            : new WP_Error('team_management_unavailable', 'Team management services are unavailable.');
        if (is_wp_error($result)) {
            self::set_flash('managers', 'error', $result->get_error_message());
            self::redirect($manager_id
                ? 'teams-and-management/managers/' . $manager_id
                : 'teams-and-management/managers');
        }
        self::set_flash('managers', 'success', 'Support Manager account deleted. Their team was already empty.');
        self::redirect('teams-and-management/managers');
    }


    public static function handle_team_capacity_save() {
        if (!is_user_logged_in()) auth_redirect();
        check_admin_referer('hc_cp_team_capacity_save');
        $manager_id = absint($_POST['manager_id'] ?? 0);
        $manager = $manager_id ? get_userdata($manager_id) : false;
        $viewer_id = get_current_user_id();
        $is_admin = current_user_can('manage_options');
        $is_support_manager = $manager && in_array('hc_support_manager', (array) $manager->roles, true);
        $is_admin_fallback = $manager && user_can($manager, 'manage_options');
        if (!$manager || (!$is_support_manager && !$is_admin_fallback)
            || (!$is_admin && (!$is_support_manager || $viewer_id !== $manager_id))) {
            wp_die('<h1>Team access denied</h1><p>You can only change capacity defaults for your own manager team.</p>', 'Team access denied', array('response'=>403));
        }
        if (!class_exists('HC_Agent_Team_Management')) {
            self::set_flash('managers', 'error', 'Team capacity services are unavailable. No values were changed.');
            self::redirect('teams-and-management/managers/' . $manager_id);
        }
        $helpcenter = isset($_POST['helpcenter_capacity']) && !is_array($_POST['helpcenter_capacity'])
            ? trim((string) wp_unslash($_POST['helpcenter_capacity'])) : '';
        $hck = isset($_POST['hck_capacity']) && !is_array($_POST['hck_capacity'])
            ? trim((string) wp_unslash($_POST['hck_capacity'])) : '';
        $result = HC_Agent_Team_Management::save_manager_capacity_overrides(
            $manager_id, array('helpcenter'=>$helpcenter,'hck'=>$hck), $viewer_id
        );
        if (is_wp_error($result)) {
            self::set_flash('managers', 'error', $result->get_error_message());
        } else {
            self::set_flash('managers', 'success', 'Team defaults saved. Individual agent overrides still take precedence.');
        }
        self::redirect('teams-and-management/managers/' . $manager_id);
    }

    public static function handle_agent_action() {
        check_admin_referer('hc_cp_agent_action');
        if (!is_user_logged_in()) {
            auth_redirect();
        }
        $agent_id = absint($_POST['agent_id'] ?? 0);
        $task = sanitize_key(wp_unslash($_POST['task'] ?? ''));
        $user = $agent_id ? get_userdata($agent_id) : false;
        if (!$user || !in_array('hc_support_agent', (array) $user->roles, true)) {
            self::set_flash('agent-directory', 'error', 'Support Agent account not found.');
            self::redirect('agent-directory');
        }
        if (!self::can_manage_directory_agent($agent_id, $task)) {
            self::set_flash('agent-directory', 'error', 'You do not have permission to perform this action for that agent.');
            self::redirect('agent-directory/' . $agent_id);
        }

        if ($task === 'queue') {
            if (!class_exists('HC_Agent_Team_Management')) {
                $result = new WP_Error('team_management_unavailable', 'Queue participation services are unavailable.');
            } else {
                $product = sanitize_key(wp_unslash($_POST['product'] ?? ''));
                $excluded = absint($_POST['excluded'] ?? 0) === 1;
                $comment = sanitize_textarea_field(wp_unslash($_POST['comment'] ?? $_POST['reason'] ?? ''));
                $reason = $excluded ? $comment : '';
                $expires_at = sanitize_text_field(wp_unslash($_POST['expires_at'] ?? ''));
                $result = HC_Agent_Team_Management::update_queue_participation(
                    $agent_id, $product, $excluded, $reason, $expires_at, get_current_user_id(), $comment
                );
            }
        } elseif ($task === 'delete') {
            if (!current_user_can('manage_options')) {
                $result = new WP_Error('administrator_required', 'Only a site administrator can delete a Support Agent account.');
            } else {
                $result = class_exists('HC_Agent_Portal')
                    ? HC_Agent_Portal::delete_support_agent_account($agent_id, get_current_user_id())
                    : new WP_Error('agent_service_unavailable', 'Agent account services are unavailable.');
            }
        } else {
            $result = class_exists('HC_Agent_Portal')
                ? HC_Agent_Portal::manage_agent_account($agent_id, $task, $_POST, get_current_user_id())
                : new WP_Error('agent_service_unavailable', 'Agent account services are unavailable.');
        }

        if (is_wp_error($result)) {
            self::set_flash('agent-directory', 'error', $result->get_error_message());
        } else {
            $message = is_array($result) ? (string) ($result['message'] ?? 'Agent details updated.') : 'Agent details updated.';
            if ($task === 'queue') $message = 'Queue participation updated. Existing assignments were not removed.';
            if ($task === 'delete') {
                self::set_flash('agent-directory', 'success', 'Support Agent account deleted. Its assigned work was returned to the appropriate product queues.');
                self::redirect('agent-directory');
            }
            self::set_flash('agent-directory', 'success', $message);
        }
        self::redirect('agent-directory/' . $agent_id);
    }

    private static function render_directory_action_form($agent_id, $task, $button_label, $fields = array(), $button_class = 'hcp-small-button') {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="hcp-agent-post-form">';
        echo '<input type="hidden" name="action" value="hc_cp_agent_action">';
        echo '<input type="hidden" name="agent_id" value="' . (int) $agent_id . '">';
        echo '<input type="hidden" name="task" value="' . esc_attr($task) . '">';
        wp_nonce_field('hc_cp_agent_action');
        foreach ($fields as $key => $value) {
            echo '<input type="hidden" name="' . esc_attr($key) . '" value="' . esc_attr((string) $value) . '">';
        }
        echo '<button type="submit" class="' . esc_attr($button_class) . '">' . wp_kses_post($button_label) . '</button>';
        echo '</form>';
    }

    /**
     * Read-only, team-scoped snapshot for the live Control Panel directory.
     * Only staff presence, product workload aggregates and queue state are returned.
     * Customer identities, ticket subjects and conversation content are never exposed.
     */
    public static function ajax_agent_directory_snapshot() {
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => 'Please sign in again.'), 401);
        }
        check_ajax_referer('hc_cp_agent_snapshot', 'nonce');

        $viewer = wp_get_current_user();
        $is_admin = current_user_can('manage_options');
        $is_manager = $viewer && in_array('hc_support_manager', (array) $viewer->roles, true);
        if (!$is_admin && !$is_manager) {
            wp_send_json_error(array('message' => 'Agent directory access is required.'), 403);
        }
        if (!class_exists('HC_Agent_Portal') || !method_exists('HC_Agent_Portal', 'get_agent_directory_data')) {
            wp_send_json_error(array('message' => 'Agent directory services are unavailable.'), 503);
        }

        $directory = HC_Agent_Portal::get_agent_directory_data(self::agent_directory_scope());
        $agents = array();
        foreach ((array) ($directory['agents'] ?? array()) as $agent) {
            if (($agent['role'] ?? 'agent') !== 'agent') continue;
            $hc = (array) ($agent['tickets']['helpcenter'] ?? array());
            $hck = (array) ($agent['tickets']['hck'] ?? array());
            $hc_queue = (array) ($agent['queue']['helpcenter'] ?? array());
            $hck_queue = (array) ($agent['queue']['hck'] ?? array());

            $agents[] = array(
                'id' => absint($agent['id'] ?? 0),
                'name' => sanitize_text_field((string) ($agent['name'] ?? '')),
                'email' => sanitize_email((string) ($agent['email'] ?? '')),
                'login' => sanitize_user((string) ($agent['login'] ?? ''), true),
                'online' => !empty($agent['online']),
                'last_seen' => sanitize_text_field((string) ($agent['last_seen'] ?? '')),
                'manager_id' => absint($agent['manager_id'] ?? 0),
                'manager_name' => sanitize_text_field((string) ($agent['manager_name'] ?? '')),
                'helpcenter_active' => is_numeric($agent['helpcenter_active'] ?? null) ? max(0, (int) $agent['helpcenter_active']) : null,
                'helpcenter_capacity' => is_numeric($agent['helpcenter_capacity'] ?? null) ? max(1, (int) $agent['helpcenter_capacity']) : null,
                'helpcenter_workload_available' => !empty($agent['helpcenter_workload_available']),
                'hck_active' => is_numeric($agent['hck_active'] ?? null) ? max(0, (int) $agent['hck_active']) : null,
                'hck_capacity' => is_numeric($agent['hck_capacity'] ?? null) ? max(1, (int) $agent['hck_capacity']) : null,
                'hck_workload_available' => !empty($agent['hck_workload_available']),
                'tickets' => array(
                    'helpcenter' => array(
                        'available' => !empty($hc['available']),
                        'total' => max(0, (int) ($hc['total'] ?? 0)),
                        'active' => max(0, (int) ($hc['active'] ?? 0)),
                        'waiting' => max(0, (int) ($hc['waiting'] ?? 0)),
                        'resolved' => max(0, (int) ($hc['resolved'] ?? 0)),
                    ),
                    'hck' => array(
                        'available' => !empty($hck['available']),
                        'total' => max(0, (int) ($hck['total'] ?? 0)),
                        'active' => max(0, (int) ($hck['active'] ?? 0)),
                        'waiting' => max(0, (int) ($hck['waiting'] ?? 0)),
                        'resolved' => max(0, (int) ($hck['resolved'] ?? 0)),
                    ),
                ),
                'queue' => array(
                    'helpcenter' => array(
                        'excluded' => !empty($hc_queue['excluded']),
                        'expires_at' => sanitize_text_field((string) ($hc_queue['expires_at'] ?? '')),
                    ),
                    'hck' => array(
                        'excluded' => !empty($hck_queue['excluded']),
                        'expires_at' => sanitize_text_field((string) ($hck_queue['expires_at'] ?? '')),
                    ),
                ),
            );
        }

        $previous_page = max(1, absint($_POST['previous_page'] ?? 1));
        $previous_history = class_exists('HC_Agent_Team_Management')
            ? HC_Agent_Team_Management::get_deleted_account_history($previous_page, 25)
            : new WP_Error('deleted_account_history_unavailable', 'Previous Support Account history is unavailable.');
        $previous_history_available = is_array($previous_history);
        $previous_accounts = array();
        $previous_total = 0;
        $previous_pages = 1;
        if ($previous_history_available) {
            $previous_total = max(0, (int) ($previous_history['total'] ?? 0));
            $previous_pages = max(1, (int) ($previous_history['pages'] ?? 1));
            foreach ((array) ($previous_history['rows'] ?? array()) as $previous) {
                $previous_accounts[] = array(
                    'user_id' => absint($previous['user_id'] ?? 0),
                    'display_name' => sanitize_text_field((string) ($previous['display_name'] ?? '')),
                    'user_login' => sanitize_user((string) ($previous['user_login'] ?? ''), true),
                    'user_email' => sanitize_email((string) ($previous['user_email'] ?? '')),
                    'role_snapshot' => sanitize_text_field((string) ($previous['role_snapshot'] ?? 'Support Agent')),
                    'status' => sanitize_key((string) ($previous['status'] ?? 'deleted')),
                    'manager_name' => sanitize_text_field((string) ($previous['manager_name'] ?? '')),
                    'availability_status' => sanitize_text_field((string) ($previous['availability_status'] ?? 'Unknown')),
                    'heartbeat_status' => sanitize_text_field((string) ($previous['heartbeat_status'] ?? 'unknown')),
                    'last_seen' => sanitize_text_field((string) ($previous['last_seen'] ?? '')),
                    'helpcenter_queue_status' => sanitize_text_field((string) ($previous['helpcenter_queue_status'] ?? 'Unknown')),
                    'hck_queue_status' => sanitize_text_field((string) ($previous['hck_queue_status'] ?? 'Unknown')),
                    'actor_name' => sanitize_text_field((string) ($previous['actor_name'] ?? 'System')),
                    'actor_email' => sanitize_email((string) ($previous['actor_email'] ?? '')),
                    'deleted_at' => sanitize_text_field((string) ($previous['deleted_at'] ?? '')),
                );
            }
        }

        wp_send_json_success(array(
            'agents' => $agents,
            'count' => count($agents),
            'previous_history_available' => $previous_history_available,
            'previous_accounts' => $previous_accounts,
            'previous_total' => $previous_total,
            'previous_page' => $previous_page,
            'previous_pages' => $previous_pages,
            'generated_at' => current_time('mysql'),
        ));
    }

    public static function render_agent_directory($agent_id = 0) {
        if (!current_user_can('manage_options') && !(wp_get_current_user() && in_array('hc_support_manager', (array) wp_get_current_user()->roles, true))) {
            echo '<div class="hcp-notice hcp-notice-error" role="alert">A Support Manager or site administrator account is required to view the Agent Directory.</div>';
            return;
        }
        if (!class_exists('HC_Agent_Portal') || !class_exists('HC_Agent_Team_Management')) {
            echo '<div class="hcp-notice hcp-notice-error" role="alert">The existing support agent services are unavailable. The directory cannot be loaded.</div>';
            return;
        }

        echo self::user_flash('agent-directory');
        $scope = self::agent_directory_scope();
        $directory = HC_Agent_Portal::get_agent_directory_data($scope);
        $agents = array_values(array_filter((array) ($directory['agents'] ?? array()), function($agent) {
            return ($agent['role'] ?? 'agent') === 'agent';
        }));

        $is_admin = current_user_can('manage_options');
        $manager_options = $is_admin ? HC_Agent_Team_Management::get_manager_options(0, true) : array();
        $manager_filter = $is_admin ? absint($_GET['manager_id'] ?? 0) : 0;
        $query = isset($_GET['q']) ? sanitize_text_field(wp_unslash($_GET['q'])) : '';
        $availability = isset($_GET['availability']) ? sanitize_key(wp_unslash($_GET['availability'])) : '';
        $queue_filter = isset($_GET['queue']) ? sanitize_key(wp_unslash($_GET['queue'])) : '';
        $workload_filter = isset($_GET['workload']) ? sanitize_key(wp_unslash($_GET['workload'])) : '';

        if ($query !== '') {
            $agents = array_values(array_filter($agents, function($agent) use ($query) {
                $haystack = (string) ($agent['name'] ?? '') . ' ' . (string) ($agent['email'] ?? '') . ' ' . (string) ($agent['login'] ?? '');
                return stripos($haystack, $query) !== false;
            }));
        }
        if ($availability === 'online' || $availability === 'offline') {
            $online = $availability === 'online';
            $agents = array_values(array_filter($agents, function($agent) use ($online) {
                return !empty($agent['online']) === $online;
            }));
        }
        if ($manager_filter) {
            $agents = array_values(array_filter($agents, function($agent) use ($manager_filter) {
                return absint($agent['manager_id'] ?? 0) === $manager_filter;
            }));
        }
        if ($queue_filter === 'helpcenter-excluded' || $queue_filter === 'hck-excluded') {
            $product = $queue_filter === 'helpcenter-excluded' ? 'helpcenter' : 'hck';
            $agents = array_values(array_filter($agents, function($agent) use ($product) {
                return !empty($agent['queue'][$product]['excluded']);
            }));
        }
        if ($workload_filter === 'at-capacity') {
            $agents = array_values(array_filter($agents, function($agent) {
                $hc = !empty($agent['helpcenter_workload_available']) && is_numeric($agent['helpcenter_active'] ?? null) && is_numeric($agent['helpcenter_capacity'] ?? null) && (int) $agent['helpcenter_active'] >= (int) $agent['helpcenter_capacity'];
                $hck = !empty($agent['hck_workload_available']) && is_numeric($agent['hck_active'] ?? null) && is_numeric($agent['hck_capacity'] ?? null) && (int) $agent['hck_active'] >= (int) $agent['hck_capacity'];
                return $hc || $hck;
            }));
        }

        if ($agent_id) {
            $selected = null;
            foreach ($agents as $agent) {
                if (absint($agent['id'] ?? 0) === absint($agent_id)) { $selected = $agent; break; }
            }
            if (!$selected) {
                echo '<div class="hcp-notice hcp-notice-error" role="alert">This agent is not in the current directory or you do not have access to their team.</div>';
                echo '<a class="hcp-home-link" href="' . esc_url(home_url('/control-panel/agent-directory/')) . '"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to Agent Directory</a>';
                return;
            }
            self::render_agent_directory_profile($selected, $is_admin, $manager_options);
            return;
        }

        ?>
        <div class="hcp-live-update-status" data-hcp-live-status role="status" aria-live="polite">
            <span class="hcp-live-update-dot" aria-hidden="true"></span>
            <span data-hcp-live-label>Connecting live agent updates…</span>
            <time data-hcp-live-updated></time>
        </div>
        <div class="hcp-directory-toolbar">
            <div><span class="hcp-kicker">SUPPORT TEAM</span><h2 id="hcpAgentDirectoryCount"><?php echo count($agents); ?> agent<?php echo count($agents) === 1 ? '' : 's'; ?></h2><p>HelpCenter and HCK workload are displayed separately. Queue exclusion never changes availability or existing assignments.</p></div>
            <?php if ($is_admin): ?><a class="hcp-primary-button" href="<?php echo esc_url(home_url('/control-panel/create-account/')); ?>"><i class="fa-solid fa-user-plus" aria-hidden="true"></i> Create Agent</a><?php endif; ?>
        </div>
        <form method="get" action="<?php echo esc_url(home_url('/control-panel/agent-directory/')); ?>" class="hcp-directory-filters">
            <label><span>Search name or email</span><input type="search" name="q" value="<?php echo esc_attr($query); ?>" placeholder="Name, email or login"></label>
            <label><span>Availability</span><select name="availability"><option value="">All availability</option><option value="online" <?php selected($availability, 'online'); ?>>Online</option><option value="offline" <?php selected($availability, 'offline'); ?>>Offline</option></select></label>
            <?php if ($is_admin): ?>
                <label><span>Manager</span><select name="manager_id"><option value="">All managers</option><?php foreach ($manager_options as $manager): ?><option value="<?php echo (int) $manager['id']; ?>" <?php selected($manager_filter, (int) $manager['id']); ?>><?php echo esc_html($manager['name']); ?></option><?php endforeach; ?></select></label>
            <?php endif; ?>
            <label><span>Queue participation</span><select name="queue"><option value="">All queues</option><option value="helpcenter-excluded" <?php selected($queue_filter, 'helpcenter-excluded'); ?>>Excluded from HelpCenter</option><option value="hck-excluded" <?php selected($queue_filter, 'hck-excluded'); ?>>Excluded from HCK Ticket</option></select></label>
            <label><span>Workload</span><select name="workload"><option value="">All workload</option><option value="at-capacity" <?php selected($workload_filter, 'at-capacity'); ?>>At capacity</option></select></label>
            <button type="submit" class="hcp-small-button"><i class="fa-solid fa-filter" aria-hidden="true"></i> Apply Filters</button>
            <a class="hcp-clear-filters" href="<?php echo esc_url(home_url('/control-panel/agent-directory/')); ?>">Clear</a>
        </form>
        <?php if (!$agents): ?>
            <div class="hcp-empty-state hcp-directory-empty-state">No agents match these filters. Clear the filters or check the manager assignment and queue settings.</div>
        <?php else: ?>
            <div class="hcp-agent-card-grid" id="hcpAgentDirectoryGrid">
                <?php foreach ($agents as $agent):
                    $id = absint($agent['id']);
                    $hc_queue = $agent['queue']['helpcenter'] ?? array();
                    $hck_queue = $agent['queue']['hck'] ?? array();
                    $hc_text = !empty($agent['helpcenter_workload_available']) ? (int) $agent['helpcenter_active'] . ' / ' . (int) $agent['helpcenter_capacity'] : 'Unavailable';
                    $hck_text = !empty($agent['hck_workload_available']) ? (int) $agent['hck_active'] . ' / ' . (int) $agent['hck_capacity'] : 'Unavailable';
                ?>
                    <article class="hcp-agent-card" data-agent-id="<?php echo $id; ?>">
                        <header class="hcp-agent-card-head">
                            <span class="hcp-agent-avatar"><?php echo esc_html(function_exists('mb_substr') ? mb_strtoupper(mb_substr((string) $agent['name'], 0, 1)) : strtoupper(substr((string) $agent['name'], 0, 1))); ?></span>
                            <div><strong><?php echo esc_html($agent['name']); ?></strong><small><?php echo esc_html($agent['email']); ?></small></div>
                            <span class="hcp-presence-pill <?php echo !empty($agent['online']) ? 'is-online' : 'is-offline'; ?>"><?php echo !empty($agent['online']) ? 'Online' : 'Offline'; ?></span>
                        </header>
                        <div class="hcp-agent-meta"><span>Manager</span><strong><?php echo esc_html($agent['manager_name'] ?: 'Administrator fallback'); ?></strong></div>
                        <div class="hcp-product-load-grid">
                            <div><span>HelpCenter</span><strong><?php echo esc_html($hc_text); ?></strong><small><?php echo (int) ($agent['tickets']['helpcenter']['total'] ?? 0); ?> tickets total</small></div>
                            <div><span>HCK Ticket</span><strong><?php echo esc_html($hck_text); ?></strong><small><?php echo (int) ($agent['tickets']['hck']['total'] ?? 0); ?> tickets total</small></div>
                        </div>
                        <div class="hcp-agent-queue-state">
                            <span class="<?php echo !empty($hc_queue['excluded']) ? 'is-excluded' : 'is-included'; ?>">HelpCenter: <?php echo !empty($hc_queue['excluded']) ? 'Excluded' : 'In queue'; ?></span>
                            <span class="<?php echo !empty($hck_queue['excluded']) ? 'is-excluded' : 'is-included'; ?>">HCK: <?php echo !empty($hck_queue['excluded']) ? 'Excluded' : 'In queue'; ?></span>
                        </div>
                        <footer><a class="hcp-home-link" href="<?php echo esc_url(home_url('/control-panel/agent-directory/' . $id . '/')); ?>">View agent profile <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></footer>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php
            $previous_page = max(1, absint($_GET['previous_page'] ?? 1));
            $previous_history = HC_Agent_Team_Management::get_deleted_account_history($previous_page, 25);
            $previous_rows = is_array($previous_history) ? (array) ($previous_history['rows'] ?? array()) : array();
            $previous_total = is_array($previous_history) ? max(0, (int) ($previous_history['total'] ?? 0)) : 0;
            $previous_pages = is_array($previous_history) ? max(1, (int) ($previous_history['pages'] ?? 1)) : 1;
        ?>
        <section class="hcp-form-card hcp-previous-account-history" id="hcpPreviousAccountHistory">
            <div class="hcp-previous-account-heading">
                <div><span class="hcp-kicker">FORMER SUPPORT USERS</span><h3>Previous Support Accounts</h3><p>Deleted Support Agent and Support Manager accounts are retained here separately from active agents. This is a read-only history; it does not restore or reactivate WordPress accounts. Only deletions recorded after this archive was enabled can be listed; older WordPress deletions did not preserve enough identity data to reconstruct.</p></div>
                <span class="hcp-previous-account-count" data-hcp-previous-count><?php echo number_format_i18n($previous_total); ?> deleted</span>
            </div>
            <?php if (is_wp_error($previous_history)): ?>
                <div class="hcp-notice hcp-notice-error" role="status"><?php echo esc_html($previous_history->get_error_message()); ?></div>
            <?php else: ?>
                <div class="hcp-empty-state" data-hcp-previous-empty <?php echo $previous_rows ? 'hidden' : ''; ?>>No deleted support accounts have been recorded yet.</div>
                <div class="hcp-previous-account-table-wrap" <?php echo $previous_rows ? '' : 'hidden'; ?>>
                    <table class="hcp-previous-account-table">
                        <thead><tr><th>Previous user</th><th>Account status</th><th>Role</th><th>Former manager</th><th>Last availability</th><th>Heartbeat</th><th>HelpCenter</th><th>HCK Ticket</th><th>Deleted by</th><th>Deleted at</th></tr></thead>
                        <tbody data-hcp-previous-account-rows>
                        <?php foreach ($previous_rows as $previous): ?>
                            <tr>
                                <td><strong><?php echo esc_html((string) ($previous['display_name'] ?: $previous['user_login'])); ?></strong><small><?php echo esc_html((string) $previous['user_email']); ?></small><small>@<?php echo esc_html((string) $previous['user_login']); ?> · ID <?php echo (int) $previous['user_id']; ?></small></td>
                                <td><span class="hcp-previous-deleted-status">Deleted</span></td>
                                <td><?php echo esc_html((string) $previous['role_snapshot']); ?></td>
                                <td><?php echo esc_html((string) ($previous['manager_name'] ?: 'No manager recorded')); ?></td>
                                <td><strong><?php echo esc_html((string) $previous['availability_status']); ?></strong><?php if (!empty($previous['last_seen'])): ?><small>Last seen <?php echo esc_html((string) $previous['last_seen']); ?></small><?php endif; ?></td>
                                <td><?php echo esc_html(ucwords(str_replace('_', ' ', (string) $previous['heartbeat_status']))); ?></td>
                                <td><?php echo esc_html((string) $previous['helpcenter_queue_status']); ?></td>
                                <td><?php echo esc_html((string) $previous['hck_queue_status']); ?></td>
                                <td><?php echo esc_html((string) ($previous['actor_name'] ?: 'System')); ?><?php if (!empty($previous['actor_email'])): ?><small><?php echo esc_html((string) $previous['actor_email']); ?></small><?php endif; ?></td>
                                <td><?php echo esc_html((string) $previous['deleted_at']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <nav class="hcp-previous-account-pagination" data-hcp-previous-pagination aria-label="Previous Support Accounts pages">
                    <span data-hcp-previous-page-label>Page <?php echo (int) $previous_page; ?> of <?php echo (int) $previous_pages; ?></span>
                    <div data-hcp-previous-page-links>
                        <?php if ($previous_page > 1): ?><a href="<?php echo esc_url(add_query_arg('previous_page', $previous_page - 1, home_url('/control-panel/agent-directory/'))); ?>">Previous</a><?php endif; ?>
                        <?php if ($previous_page < $previous_pages): ?><a href="<?php echo esc_url(add_query_arg('previous_page', $previous_page + 1, home_url('/control-panel/agent-directory/'))); ?>">Next</a><?php endif; ?>
                    </div>
                </nav>
            <?php endif; ?>
        </section>
        <?php
    }

    public static function render_agent_ticket_history($agent_id) {
        if (!current_user_can('manage_options') && !(wp_get_current_user() && in_array('hc_support_manager', (array) wp_get_current_user()->roles, true))) {
            echo '<div class="hcp-notice hcp-notice-error" role="alert">A Support Manager or site administrator account is required to view ticket history.</div>';
            return;
        }
        if (!class_exists('HC_Agent_Portal') || !class_exists('HC_Operations_Console')) {
            echo '<div class="hcp-notice hcp-notice-error" role="alert">The agent directory or ticket history service is unavailable.</div>';
            return;
        }

        $agent_id = absint($agent_id);
        $scope = self::agent_directory_scope();
        $directory = HC_Agent_Portal::get_agent_directory_data($scope);
        $agents = array_values(array_filter((array) ($directory['agents'] ?? array()), static function($agent) {
            return ($agent['role'] ?? 'agent') === 'agent';
        }));
        $selected_agent = null;
        foreach ($agents as $agent) {
            if (absint($agent['id'] ?? 0) === $agent_id) {
                $selected_agent = $agent;
                break;
            }
        }
        if (!$selected_agent) {
            echo '<div class="hcp-notice hcp-notice-error" role="alert">This agent is not in the current directory or you do not have access to their team.</div>';
            echo '<a class="hcp-home-link" href="' . esc_url(home_url('/control-panel/agent-directory/')) . '"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to Agent Directory</a>';
            return;
        }

        $history_url = home_url('/control-panel/agent-directory/' . $agent_id . '/tickets/');
        $filters = array(
            'search' => isset($_GET['search']) && !is_array($_GET['search']) ? sanitize_text_field(wp_unslash($_GET['search'])) : '',
            'product' => isset($_GET['product']) && !is_array($_GET['product']) ? sanitize_key(wp_unslash($_GET['product'])) : 'all',
            'status' => isset($_GET['status']) && !is_array($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : '',
            'priority' => isset($_GET['priority']) && !is_array($_GET['priority']) ? sanitize_key(wp_unslash($_GET['priority'])) : '',
            'date_from' => isset($_GET['date_from']) && !is_array($_GET['date_from']) ? sanitize_text_field(wp_unslash($_GET['date_from'])) : '',
            'date_to' => isset($_GET['date_to']) && !is_array($_GET['date_to']) ? sanitize_text_field(wp_unslash($_GET['date_to'])) : '',
        );
        $ticket_page = max(1, absint($_GET['ticket_page'] ?? 1));
        $history = HC_Operations_Console::agent_all_tickets($agent_id, $ticket_page, 25, $filters);
        $history_rows = is_array($history) ? (array) ($history['rows'] ?? array()) : array();
        $history_total = is_array($history) ? max(0, (int) ($history['total'] ?? 0)) : 0;
        $history_page = is_array($history) ? max(1, (int) ($history['page'] ?? 1)) : 1;
        $history_pages = is_array($history) ? max(1, (int) ($history['pages'] ?? 1)) : 1;
        $history_filters = is_array($history) ? (array) ($history['filters'] ?? array()) : $filters;
        $status_options = array(
            '' => 'All statuses',
            'open' => 'Open',
            'in_progress' => 'In progress',
            'awaiting_reply' => 'Awaiting reply',
            'queued' => 'Queued',
            'active' => 'Active',
            'waiting_agent' => 'Waiting for agent',
            'waiting_customer' => 'Waiting for customer',
            'pending_email' => 'Pending email',
            'resolved' => 'Resolved',
            'closed' => 'Closed',
            'converted' => 'Converted',
        );
        $priority_options = array(
            '' => 'All priorities',
            'low' => 'Low',
            'normal' => 'Normal',
            'medium' => 'Medium',
            'high' => 'High',
            'urgent' => 'Urgent',
        );
        $query_args = array_filter(array(
            'search' => (string) ($history_filters['search'] ?? ''),
            'product' => (string) ($history_filters['product'] ?? 'all') !== 'all' ? (string) $history_filters['product'] : '',
            'status' => (string) ($history_filters['status'] ?? ''),
            'priority' => (string) ($history_filters['priority'] ?? ''),
            'date_from' => (string) ($history_filters['date_from'] ?? ''),
            'date_to' => (string) ($history_filters['date_to'] ?? ''),
        ), static function($value) { return $value !== ''; });
        $page_url = static function($page) use ($history_url, $query_args) {
            return add_query_arg(array_merge($query_args, array('ticket_page' => max(1, absint($page)))), $history_url);
        };
        ?>
        <section class="hcp-agent-history-page">
            <div class="hcp-agent-history-heading">
                <div>
                    <a class="hcp-home-link" href="<?php echo esc_url(home_url('/control-panel/agent-directory/' . $agent_id . '/')); ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to agent profile</a>
                    <span class="hcp-kicker">AGENT TICKET HISTORY</span>
                    <h2><?php echo esc_html((string) ($selected_agent['name'] ?? 'Support Agent')); ?> · All tickets</h2>
                    <p><?php echo esc_html((string) ($selected_agent['email'] ?? '')); ?> · Search the retained HelpCenter and HCK records for this agent.</p>
                </div>
                <?php if (is_array($history)): ?><span class="hcp-ticket-history-count"><?php echo number_format_i18n($history_total); ?> matching tickets</span><?php endif; ?>
            </div>

            <section class="hcp-form-card hcp-agent-history-filters">
                <div class="hcp-agent-performance-heading"><div><span class="hcp-kicker">FIND A TICKET</span><h3>Filters</h3><p>Filters use ordinary GET navigation, so you can bookmark or share a filtered view with someone who has access to this agent.</p></div></div>
                <form method="get" action="<?php echo esc_url($history_url); ?>" class="hcp-ticket-history-filter-form">
                    <label><span>Search tickets</span><input type="search" name="search" value="<?php echo esc_attr((string) ($history_filters['search'] ?? '')); ?>" placeholder="Ticket number, subject or customer"></label>
                    <label><span>Product</span><select name="product"><option value="all" <?php selected((string) ($history_filters['product'] ?? 'all'), 'all'); ?>>All products</option><option value="helpcenter" <?php selected((string) ($history_filters['product'] ?? 'all'), 'helpcenter'); ?>>HelpCenter</option><option value="hck" <?php selected((string) ($history_filters['product'] ?? 'all'), 'hck'); ?>>HCK Ticket</option></select></label>
                    <label><span>Status</span><select name="status"><?php foreach ($status_options as $value => $label): ?><option value="<?php echo esc_attr($value); ?>" <?php selected((string) ($history_filters['status'] ?? ''), $value); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label>
                    <label><span>Priority</span><select name="priority"><?php foreach ($priority_options as $value => $label): ?><option value="<?php echo esc_attr($value); ?>" <?php selected((string) ($history_filters['priority'] ?? ''), $value); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label>
                    <label><span>Created from</span><input type="date" name="date_from" value="<?php echo esc_attr((string) ($history_filters['date_from'] ?? '')); ?>"></label>
                    <label><span>Created to</span><input type="date" name="date_to" value="<?php echo esc_attr((string) ($history_filters['date_to'] ?? '')); ?>"></label>
                    <div class="hcp-ticket-history-filter-actions"><button type="submit" class="hcp-primary-button"><i class="fa-solid fa-filter" aria-hidden="true"></i> Apply filters</button><a class="hcp-clear-filters" href="<?php echo esc_url($history_url); ?>">Clear filters</a></div>
                </form>
            </section>

            <section class="hcp-surface hcp-agent-history-results">
                <div class="hcp-section-heading"><div><h3>Ticket records</h3><p><?php echo is_array($history) ? number_format_i18n($history_total) . ' matching records · ' . number_format_i18n(count($history_rows)) . ' shown on this page.' : 'History could not be loaded.'; ?></p></div></div>
                <?php if (is_wp_error($history)): ?>
                    <div class="hcp-notice hcp-notice-error" role="status"><?php echo esc_html($history->get_error_message()); ?></div>
                <?php elseif (empty($history['available'])): ?>
                    <div class="hcp-empty-state">Ticket history storage is not available on this installation.</div>
                <?php elseif (!$history_rows): ?>
                    <div class="hcp-empty-state">No tickets match the selected filters.</div>
                <?php else: ?>
                    <div class="hcp-profile-history-table-wrap">
                        <table class="hcp-profile-history-table">
                            <thead><tr><th>Product</th><th>Ticket</th><th>Customer</th><th>Status</th><th>Priority</th><th>Created</th><th>Last activity</th><th></th></tr></thead>
                            <tbody>
                            <?php foreach ($history_rows as $history_ticket):
                                $history_source = ($history_ticket['source'] ?? '') === 'helpcenter' ? 'HelpCenter' : 'HCK Ticket';
                                $history_status = ucwords(str_replace(array('_', '-'), ' ', (string) ($history_ticket['status'] ?? 'Unknown')));
                                $history_url = (string) ($history_ticket['url'] ?? '');
                            ?>
                                <tr>
                                    <td><span class="hcp-profile-ticket-kind"><?php echo esc_html(strtoupper($history_source)); ?></span></td>
                                    <td><a class="hcp-history-ticket-link" href="<?php echo esc_url($history_url); ?>"><strong><?php echo esc_html((string) ($history_ticket['number'] ?? ('#' . (int) ($history_ticket['id'] ?? 0)))); ?></strong><span><?php echo esc_html((string) ($history_ticket['subject'] ?? 'Support request')); ?></span></a></td>
                                    <td><?php echo esc_html((string) ($history_ticket['customer'] ?? 'Customer')); ?></td>
                                    <td><span class="hcp-history-status"><?php echo esc_html($history_status); ?></span></td>
                                    <td><?php echo esc_html(ucfirst((string) ($history_ticket['priority'] ?? 'normal'))); ?></td>
                                    <td><?php echo esc_html((string) ($history_ticket['created_at'] ?? '')); ?></td>
                                    <td><?php echo esc_html((string) ($history_ticket['updated_at'] ?? $history_ticket['created_at'] ?? '')); ?></td>
                                    <td><a class="hcp-small-button" href="<?php echo esc_url($history_url); ?>">Open ticket <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="hcp-wp-user-pagination hcp-ticket-history-pagination">
                        <span>Showing <?php echo number_format_i18n(($history_page - 1) * 25 + 1); ?>–<?php echo number_format_i18n(min($history_total, ($history_page - 1) * 25 + count($history_rows))); ?> of <?php echo number_format_i18n($history_total); ?> tickets</span>
                        <div>
                            <?php if ($history_page > 1): ?><a href="<?php echo esc_url($page_url($history_page - 1)); ?>"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i> Previous</a><?php endif; ?>
                            <strong>Page <?php echo number_format_i18n($history_page); ?> of <?php echo number_format_i18n($history_pages); ?></strong>
                            <?php if ($history_page < $history_pages): ?><a href="<?php echo esc_url($page_url($history_page + 1)); ?>">Next <i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a><?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </section>
            <p class="hcp-agent-performance-footnote">History uses retained current-assignee, closure ownership, agent-authored message and ticket-log records. Tickets reassigned before any retained agent activity cannot be attributed retroactively.</p>
        </section>
        <?php
    }

    private static function render_agent_directory_profile($agent, $is_admin, $manager_options) {
        $id = absint($agent['id']);
        $hc_queue = $agent['queue']['helpcenter'] ?? array();
        $hck_queue = $agent['queue']['hck'] ?? array();
        $hc_records = (array) ($agent['tickets']['helpcenter'] ?? array());
        $hck_records = (array) ($agent['tickets']['hck'] ?? array());
        $hc_open_work = max(0, (int) ($hc_records['total'] ?? 0) - (int) ($hc_records['resolved'] ?? 0));
        $hck_open_work = max(0, (int) ($hck_records['total'] ?? 0) - (int) ($hck_records['resolved'] ?? 0));
        $hc_workload_verified = !empty($hc_records['available']);
        $hck_workload_verified = !empty($hck_records['available']);
        $hc_capacity = is_numeric($agent['helpcenter_capacity'] ?? null) ? (int) $agent['helpcenter_capacity'] : 1;
        $hck_capacity = is_numeric($agent['hck_capacity'] ?? null) ? (int) $agent['hck_capacity'] : 15;
        $hc_source = function_exists('hck_get_agent_capacity_source') ? hck_get_agent_capacity_source($id, 'helpcenter') : 'global';
        $hck_source = function_exists('hck_get_agent_capacity_source') ? hck_get_agent_capacity_source($id, 'hck') : 'global';
        $source_labels = array('individual'=>'Individual override','team'=>'Manager/team default','global'=>'Global default','unavailable'=>'Unavailable');
        $profile_metrics = class_exists('HC_Operations_Console')
            ? HC_Operations_Console::agent_profile_metrics($id)
            : new WP_Error('agent_profile_metrics_unavailable', 'Operational metrics are unavailable.');

        $profile_metrics_available = is_array($profile_metrics);
        $profile_metrics = $profile_metrics_available ? $profile_metrics : array();
        $format_profile_duration = static function($seconds) {
            $seconds = max(0, (int) $seconds);
            if ($seconds < 60) return $seconds . 's';
            $minutes = (int) floor($seconds / 60);
            if ($minutes < 60) return $minutes . 'm ' . ($seconds % 60) . 's';
            $hours = (int) floor($minutes / 60);
            return $hours . 'h ' . ($minutes % 60) . 'm';
        };
        $format_profile_minutes = static function($minutes) {
            if ($minutes === null || !is_numeric($minutes)) return 'Not recorded';
            $minutes = max(0, (float) $minutes);
            if ($minutes < 60) return round($minutes) . ' min';
            $hours = (int) floor($minutes / 60);
            return $hours . 'h ' . (int) round($minutes % 60) . 'm';
        };
        ?>
        <div class="hcp-live-update-status" data-hcp-live-status role="status" aria-live="polite">
            <span class="hcp-live-update-dot" aria-hidden="true"></span>
            <span data-hcp-live-label>Connecting live agent updates…</span>
            <time data-hcp-live-updated></time>
        </div>
        <div class="hcp-directory-toolbar">
            <div><a class="hcp-home-link" href="<?php echo esc_url(home_url('/control-panel/agent-directory/')); ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to Agent Directory</a><span class="hcp-kicker">AGENT PROFILE</span><h2><?php echo esc_html($agent['name']); ?></h2><p><?php echo esc_html($agent['email']); ?> · <?php echo esc_html($agent['login']); ?></p></div>
            <span class="hcp-presence-pill <?php echo !empty($agent['online']) ? 'is-online' : 'is-offline'; ?>" data-hcp-live-presence><?php echo !empty($agent['online']) ? 'Online' : 'Offline'; ?></span>
        </div>
        <div class="hcp-role-summary" data-hcp-agent-profile data-agent-id="<?php echo $id; ?>">
            <article><span>HelpCenter active / capacity</span><strong data-hcp-live-helpcenter><?php echo esc_html(!empty($agent['helpcenter_workload_available']) ? (int) $agent['helpcenter_active'] . ' / ' . $hc_capacity : 'Unavailable'); ?></strong><small>HelpCenter conversation workload only</small></article>
            <article><span>HCK active / capacity</span><strong data-hcp-live-hck><?php echo esc_html(!empty($agent['hck_workload_available']) ? (int) $agent['hck_active'] . ' / ' . $hck_capacity : 'Unavailable'); ?></strong><small>HCK Ticket workload only</small></article>
            <article><span>Manager</span><strong data-hcp-live-manager><?php echo esc_html($agent['manager_name'] ?: 'Administrator fallback'); ?></strong><small>One manager relationship per agent</small></article>
        </div>

        <section class="hcp-form-card hcp-agent-performance-card">
            <div class="hcp-agent-performance-heading">
                <div><span class="hcp-kicker">RECORDED OPERATIONAL METRICS</span><h3>Performance &amp; availability</h3><p>Measurements come from the existing HelpCenter and HCK records, availability ledger and retained message timestamps. Missing data is shown as unavailable, not estimated.</p></div>
                <?php if (!empty($profile_metrics['heartbeat_status'])): ?><span class="hcp-profile-metric-state"><?php echo esc_html(ucwords(str_replace('_',' ',(string)$profile_metrics['heartbeat_status']))); ?> heartbeat</span><?php endif; ?>
            </div>
            <?php if (!$profile_metrics_available): ?>
                <div class="hcp-notice" role="status"><?php echo esc_html($profile_metrics instanceof WP_Error ? $profile_metrics->get_error_message() : 'Operational metrics could not be loaded.'); ?></div>
            <?php else: ?>
                <div class="hcp-agent-performance-grid">
                    <article><span>Resolved · 30 days</span><strong><?php echo number_format_i18n((int)($profile_metrics['resolved_30d'] ?? 0)); ?></strong><small>Closed/resolved records across both products</small></article>
                    <article><span>Follow-up tickets · 30 days</span><strong><?php echo ($profile_metrics['followups_created_30d'] ?? null) === null ? 'Not tracked' : number_format_i18n((int)$profile_metrics['followups_created_30d']); ?></strong><small>Follow-up HCK tickets created from support records</small></article>
                    <article><span>Resolved · last 7 days</span><strong><?php echo number_format_i18n((int)($profile_metrics['resolved_7d'] ?? 0)); ?></strong><small>Compared with <?php echo number_format_i18n((int)($profile_metrics['resolved_previous_7d'] ?? 0)); ?> in the previous 7 days</small></article>
                    <article><span>HCK SLA overdue</span><strong><?php echo number_format_i18n((int)($profile_metrics['overdue'] ?? 0)); ?></strong><small>Open HCK tickets with a breached first-response or resolution target</small></article>
                    <article><span>Average first response · HCK</span><strong><?php echo esc_html($format_profile_minutes($profile_metrics['avg_response_minutes'] ?? null)); ?></strong><small>Based only on retained public reply timestamps</small></article>
                    <article><span>Average resolution · HCK</span><strong><?php echo esc_html($format_profile_minutes($profile_metrics['avg_resolution_minutes'] ?? null)); ?></strong><small>Based only on retained resolved/closed timestamps</small></article>
                </div>
                <div class="hcp-agent-performance-detail-grid">
                    <section><h4>Availability &amp; session</h4><dl>
                        <div><dt>Available time today</dt><dd><?php echo esc_html($format_profile_duration($profile_metrics['available_seconds_today'] ?? 0)); ?></dd></div>
                        <div><dt>Current available session</dt><dd><?php echo !empty($profile_metrics['online']) ? esc_html($format_profile_duration($profile_metrics['current_available_seconds'] ?? 0)) : 'Not currently available'; ?></dd></div>
                        <div><dt>Available since</dt><dd><?php echo !empty($profile_metrics['available_since']) ? esc_html((string)$profile_metrics['available_since']) : 'Not currently available'; ?></dd></div>
                        <div><dt>Last workspace heartbeat</dt><dd><?php echo !empty($profile_metrics['last_seen']) ? esc_html((string)$profile_metrics['last_seen']) : 'Not recorded'; ?></dd></div>
                        <div><dt>Presence state</dt><dd><?php echo !empty($profile_metrics['force_logged_out']) ? 'Forced logout' : (!empty($profile_metrics['online']) ? 'Available' : (!empty($profile_metrics['is_available']) ? 'Heartbeat unavailable' : 'Offline')); ?></dd></div>
                    </dl></section>
                    <section><h4>HelpCenter waiting &amp; routing</h4><dl>
                        <div><dt>Waiting for agent reply</dt><dd><?php echo number_format_i18n((int)($profile_metrics['hc_waiting_agent'] ?? 0)); ?></dd></div>
                        <div><dt>Waiting for customer</dt><dd><?php echo number_format_i18n((int)($profile_metrics['hc_waiting_customer'] ?? 0)); ?></dd></div>
                        <div><dt>Longest agent wait</dt><dd><?php echo esc_html($format_profile_duration($profile_metrics['hc_oldest_agent_wait_seconds'] ?? 0)); ?></dd></div>
                        <div><dt>Longest customer wait</dt><dd><?php echo esc_html($format_profile_duration($profile_metrics['hc_oldest_customer_wait_seconds'] ?? 0)); ?></dd></div>
                        <div><dt>Routing readiness</dt><dd><?php echo esc_html((string)($profile_metrics['hc_routing_label'] ?? 'Unavailable')); ?></dd></div>
                    </dl><p><?php echo esc_html((string)($profile_metrics['hc_routing_reason'] ?? 'HelpCenter routing status not recorded.')); ?></p></section>
                    <section><h4>HCK Ticket waiting &amp; routing</h4><dl>
                        <div><dt>Waiting for agent reply</dt><dd><?php echo number_format_i18n((int)($profile_metrics['hck_waiting_agent'] ?? 0)); ?></dd></div>
                        <div><dt>Waiting for customer</dt><dd><?php echo number_format_i18n((int)($profile_metrics['hck_waiting_customer'] ?? 0)); ?></dd></div>
                        <div><dt>Longest agent wait</dt><dd><?php echo esc_html($format_profile_duration($profile_metrics['hck_oldest_agent_wait_seconds'] ?? 0)); ?></dd></div>
                        <div><dt>Longest customer wait</dt><dd><?php echo esc_html($format_profile_duration($profile_metrics['hck_oldest_customer_wait_seconds'] ?? 0)); ?></dd></div>
                        <div><dt>Routing readiness</dt><dd><?php echo esc_html((string)($profile_metrics['hck_routing_label'] ?? 'Unavailable')); ?></dd></div>
                    </dl><p><?php echo esc_html((string)($profile_metrics['hck_routing_reason'] ?? 'HCK routing status not recorded.')); ?></p></section>
                </div>
                <p class="hcp-agent-performance-footnote">HCK does not persist a separate assigned_at timestamp, so an HCK handling duration is not inferred. Average response and resolution times are shown only when the source timestamps exist.</p>
                <?php
                    $assigned_profile_tickets = (array) ($profile_metrics['assigned_tickets'] ?? array());
                    $hc_assigned_count = count(array_filter($assigned_profile_tickets, static function($ticket) { return ($ticket['source'] ?? '') === 'helpcenter'; }));
                    $hck_assigned_count = count(array_filter($assigned_profile_tickets, static function($ticket) { return ($ticket['source'] ?? '') === 'hck'; }));
                ?>
                <div class="hcp-profile-assigned-work">
                    <div class="hcp-profile-assigned-heading"><div><h4>Currently assigned work</h4><p><?php echo number_format_i18n($hc_assigned_count); ?> HelpCenter conversations · <?php echo number_format_i18n($hck_assigned_count); ?> HCK actionable tickets in the latest record snapshot.</p></div><span><?php echo number_format_i18n(count($assigned_profile_tickets)); ?> records</span></div>
                    <?php if (!$assigned_profile_tickets): ?>
                        <div class="hcp-empty-state">No active assigned records appear in the latest snapshot.</div>
                    <?php else: ?>
                        <div class="hcp-profile-assigned-grid">
                            <?php foreach ($assigned_profile_tickets as $ticket):
                                $ticket_source = ($ticket['source'] ?? '') === 'helpcenter' ? 'HelpCenter' : 'HCK Ticket';
                                $assignment_age = isset($ticket['assignment_age_seconds']) && is_numeric($ticket['assignment_age_seconds'])
                                    ? (int) $ticket['assignment_age_seconds']
                                    : null;
                                $reply_wait = isset($ticket['reply_wait_seconds']) && is_numeric($ticket['reply_wait_seconds'])
                                    ? (int) $ticket['reply_wait_seconds']
                                    : null;
                            ?>
                                <a class="hcp-profile-assigned-ticket" href="<?php echo esc_url((string)($ticket['url'] ?? home_url('/control-panel/agent-directory/' . $id . '/'))); ?>" target="_blank" rel="noopener noreferrer">
                                    <span class="hcp-profile-ticket-kind"><?php echo esc_html(strtoupper($ticket_source)); ?></span>
                                    <strong><?php echo esc_html((string)($ticket['number'] ?? ('#' . (int)($ticket['id'] ?? 0))) . ' · ' . (string)($ticket['subject'] ?? 'Support request')); ?></strong>
                                    <small><?php echo esc_html((string)($ticket['customer'] ?? 'Customer') . ' · ' . (string)($ticket['status'] ?? '') . ' · ' . (string)($ticket['priority'] ?? 'normal')); ?></small>
                                    <em><?php echo esc_html((string)($ticket['updated_at'] ?? $ticket['created_at'] ?? '')); ?><?php if ($assignment_age !== null): ?> · Assigned <?php echo esc_html($format_profile_duration($assignment_age)); ?><?php endif; ?><?php if ($reply_wait !== null && $reply_wait > 0): ?> · Reply wait <?php echo esc_html($format_profile_duration($reply_wait)); ?><?php endif; ?></em>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>

        <?php if (class_exists('HC_Operations_Console')) { HC_Operations_Console::render_agent_performance_dashboard($id, home_url('/control-panel/agent-directory/' . $id . '/')); } ?>

        <section class="hcp-form-card hcp-agent-ticket-history" id="hcpAgentTicketHistory">
            <div class="hcp-agent-performance-heading">
                <div><span class="hcp-kicker">FULL TICKET RECORD</span><h3>View all tickets</h3><p>Open this agent’s complete HelpCenter and HCK ticket history on its own page. Search tickets and filter by product, status, priority and date range.</p></div>
                <a class="hcp-primary-button" href="<?php echo esc_url(home_url('/control-panel/agent-directory/' . $id . '/tickets/')); ?>">View all tickets <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            </div>
        </section>

        <div class="hcp-agent-manage-grid">
            <section class="hcp-form-card">
                <h3>Availability &amp; Session</h3>
                <p>Availability is separate from queue participation. Existing assignments remain with this agent when a queue is excluded.</p>
                <div class="hcp-form-foot">
                    <span>Current status: <strong data-hcp-live-availability><?php echo !empty($agent['online']) ? 'Online' : 'Offline'; ?></strong></span>
                    <?php self::render_directory_action_form($id, 'availability', !empty($agent['online']) ? 'Mark Offline' : 'Mark Available', array('available' => !empty($agent['online']) ? 0 : 1)); ?>
                </div>
                <?php if ($is_admin): ?>
                    <div class="hcp-form-foot">
                        <span>End all WordPress sessions and return assigned work to queues.</span>
                        <?php self::render_directory_action_form($id, 'force_logout', 'Force Logout', array(), 'hcp-small-button is-danger'); ?>
                    </div>
                <?php endif; ?>
            </section>

            <section class="hcp-form-card">
                <h3>Manager Assignment</h3>
                <p>Changing the manager does not move active conversations or tickets. Only an administrator can reassign an agent.</p>
                <?php if ($is_admin): ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hcp-standard-form">
                        <input type="hidden" name="action" value="hc_cp_assign_agent_manager">
                        <input type="hidden" name="agent_id" value="<?php echo $id; ?>">
                        <?php wp_nonce_field('hc_cp_assign_agent_manager'); ?>
                        <label class="hcp-inline-field"><span>Assigned manager</span><select name="manager_id" required><?php foreach ($manager_options as $manager): ?><option value="<?php echo (int) $manager['id']; ?>" <?php selected((int) ($agent['manager_id'] ?? 0), (int) $manager['id']); ?>><?php echo esc_html($manager['name']); ?></option><?php endforeach; ?></select></label>
                        <button type="submit" class="hcp-small-button">Save Manager</button>
                    </form>
                <?php else: ?>
                    <p class="hcp-current-manager"><?php echo esc_html($agent['manager_name'] ?: 'Administrator fallback'); ?></p>
                <?php endif; ?>
            </section>

            <section class="hcp-form-card">
                <h3>Independent Workload Limits</h3>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hcp-standard-form hcp-capacity-form">
                    <input type="hidden" name="action" value="hc_cp_agent_action"><input type="hidden" name="agent_id" value="<?php echo $id; ?>"><input type="hidden" name="task" value="capacity">
                    <?php wp_nonce_field('hc_cp_agent_action'); ?>
                    <label><span>HelpCenter conversation capacity</span><input type="number" name="capacity" min="1" max="500" step="1" value="<?php echo $hc_capacity; ?>" required><small>Effective source: <?php echo esc_html($source_labels[$hc_source] ?? 'Unavailable'); ?>. Does not change HCK Ticket capacity.</small></label>
                    <button type="submit" class="hcp-small-button">Save Individual HelpCenter Limit</button>
                </form>
                <?php if ($hc_source === 'individual') self::render_directory_action_form($id, 'reset_capacity', 'Use Team / Global Default'); ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hcp-standard-form hcp-capacity-form">
                    <input type="hidden" name="action" value="hc_cp_agent_action"><input type="hidden" name="agent_id" value="<?php echo $id; ?>"><input type="hidden" name="task" value="hck_capacity">
                    <?php wp_nonce_field('hc_cp_agent_action'); ?>
                    <label><span>HCK Ticket capacity</span><input type="number" name="capacity" min="1" max="500" step="1" value="<?php echo $hck_capacity; ?>" required><small>Effective source: <?php echo esc_html($source_labels[$hck_source] ?? 'Unavailable'); ?>. Does not change HelpCenter conversation capacity.</small></label>
                    <button type="submit" class="hcp-small-button">Save Individual HCK Limit</button>
                </form>
                <?php if ($hck_source === 'individual') self::render_directory_action_form($id, 'reset_hck_capacity', 'Use Team / Global Default'); ?>
            </section>

            <section class="hcp-form-card hcp-queue-access-card">
                <h3>Queue Participation &amp; Read-only Access</h3>
                <p>Removing an agent from a product queue switches that product to read-only. They can still view existing records and download attachments, but cannot reply, send messages, add notes, claim, edit, upload or receive new assignments. HelpCenter and HCK are checked independently.</p>
                <?php foreach (array('helpcenter'=>'HelpCenter','hck'=>'HCK Ticket') as $product => $label):
                    $state = $product === 'helpcenter' ? $hc_queue : $hck_queue;
                    $excluded = !empty($state['excluded']);
                    $records = $product === 'helpcenter' ? $hc_records : $hck_records;
                    $workload_verified = $product === 'helpcenter' ? $hc_workload_verified : $hck_workload_verified;
                    $unresolved = $product === 'helpcenter' ? $hc_open_work : $hck_open_work;
                    $can_remove = $workload_verified && $unresolved === 0;
                ?>
                    <div class="hcp-queue-editor" data-hcp-queue-product="<?php echo esc_attr($product); ?>">
                        <div class="hcp-queue-editor-head">
                            <div><strong><?php echo esc_html($label); ?></strong><small data-hcp-queue-state-label><?php echo $excluded ? 'Removed from queue · read-only access' : 'Included · eligible for new assignments'; ?><?php if (!empty($state['expires_at'])) echo ' · Until ' . esc_html($state['expires_at']); ?></small></div>
                            <span class="hcp-queue-mode <?php echo $excluded ? 'is-readonly' : 'is-included'; ?>" data-hcp-queue-mode><?php echo $excluded ? 'READ-ONLY' : 'IN QUEUE'; ?></span>
                        </div>
                        <p class="hcp-queue-workload <?php echo !$workload_verified ? 'is-unknown' : ($unresolved > 0 ? 'has-open-work' : 'is-clear'); ?>" data-hcp-queue-workload>
                            <?php if (!$workload_verified): ?>
                                Workload could not be verified. Queue removal is blocked until the record count is available.
                            <?php elseif ($unresolved > 0): ?>
                                <?php echo (int) $unresolved; ?> unresolved assigned record(s) (<?php echo (int) ($records['active'] ?? 0); ?> active · <?php echo (int) ($records['waiting'] ?? 0); ?> waiting). Resolve or close every assigned record before removal.
                            <?php else: ?>
                                No unresolved assigned work. This agent is eligible for queue removal.
                            <?php endif; ?>
                        </p>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hcp-standard-form">
                            <input type="hidden" name="action" value="hc_cp_agent_action"><input type="hidden" name="agent_id" value="<?php echo $id; ?>"><input type="hidden" name="task" value="queue"><input type="hidden" name="product" value="<?php echo esc_attr($product); ?>">
                            <?php wp_nonce_field('hc_cp_agent_action'); ?>
                            <label><span>Queue access</span><select name="excluded">
                                <option value="0" <?php selected(!$excluded); ?>>Restore queue access</option>
                                <option value="1" <?php selected($excluded); ?> <?php disabled(!$excluded && !$can_remove); ?>>Remove from queue (read-only)</option>
                            </select></label>
                            <label><span>Manager comment (required)</span><textarea name="comment" rows="3" maxlength="2000" required placeholder="<?php echo $excluded ? 'Explain why queue access is being restored.' : 'Explain why this agent should be removed from the queue.'; ?>"></textarea><small>Saved with your name, email and timestamp in the permanent queue audit history.</small></label>
                            <label><span>Expiry (optional)</span><input type="datetime-local" name="expires_at" value="<?php echo $excluded && !empty($state['expires_at']) ? esc_attr(mysql2date('Y-m-d\\TH:i', $state['expires_at'])) : ''; ?>"><small>Leave blank for permanent removal until a manager restores access.</small></label>
                            <button type="submit" class="hcp-small-button" <?php disabled(!$excluded && !$can_remove); ?>><?php echo $excluded ? 'Restore Queue Access' : ($can_remove ? 'Remove from Queue' : 'Resolve / Verify Work First'); ?></button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </section>

            <?php
                global $wpdb;
                $queue_audit_table = $wpdb->prefix . 'hc_agent_team_audit';
                $queue_history_page = max(1, absint($_GET['queue_history_page'] ?? 1));
                $queue_history_per_page = 25;
                $queue_history_total = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$queue_audit_table} WHERE subject_id=%d AND action_key IN ('queue_helpcenter','queue_hck')",
                    $id
                ));
                $queue_history_pages = max(1, (int) ceil($queue_history_total / $queue_history_per_page));
                if ($queue_history_page > $queue_history_pages) $queue_history_page = $queue_history_pages;
                $queue_history_offset = ($queue_history_page - 1) * $queue_history_per_page;
                $queue_history = $wpdb->get_results($wpdb->prepare(
                    "SELECT * FROM {$queue_audit_table} WHERE subject_id=%d AND action_key IN ('queue_helpcenter','queue_hck') ORDER BY id DESC LIMIT %d OFFSET %d",
                    $id,
                    $queue_history_per_page,
                    $queue_history_offset
                ));
                $queue_history_url = home_url('/control-panel/agent-directory/' . $id . '/');
            ?>
            <section class="hcp-form-card hcp-agent-queue-history">
                <h3>Queue Participation History</h3>
                <p>Every exclusion, restoration and automatic expiry is retained with its actor and recorded comment.</p>
                <?php if (!$queue_history): ?>
                    <div class="hcp-empty-state">No queue participation changes have been recorded for this agent.</div>
                <?php else: ?>
                    <div class="hcp-agent-history-table-wrap"><table class="hcp-agent-history-table"><thead><tr><th>Product</th><th>Change</th><th>Changed by</th><th>Comment</th><th>Date</th></tr></thead><tbody>
                    <?php foreach ($queue_history as $event):
                        $actor = get_userdata((int) $event->actor_id);
                        $actor_name = !empty($event->actor_name) ? (string) $event->actor_name : ($actor ? (string) ($actor->display_name ?: $actor->user_login) : 'System');
                        $actor_email = !empty($event->actor_email) ? (string) $event->actor_email : ($actor ? (string) $actor->user_email : '');
                        $new_value = json_decode((string) $event->new_value, true);
                        $excluded_now = is_array($new_value) && !empty($new_value['excluded']);
                    ?>
                        <tr><td><?php echo esc_html(strtoupper(substr((string) $event->action_key, 6))); ?></td>
                            <td><span class="hcp-history-state <?php echo $excluded_now ? 'is-excluded' : 'is-included'; ?>"><?php echo $excluded_now ? 'Excluded' : 'Included'; ?></span></td>
                            <td><?php echo esc_html($actor_name); ?><?php if ($actor_email !== ''): ?><small><?php echo esc_html($actor_email); ?></small><?php endif; ?></td>
                            <td><?php echo esc_html((string) ($event->comment ?? '')); ?></td>
                            <td><?php echo esc_html((string) $event->created_at); ?></td></tr>
                    <?php endforeach; ?>
                    </tbody></table></div>
                    <?php if ($queue_history_pages > 1): ?>
                        <nav class="hcp-agent-history-pagination" aria-label="Queue history pages">
                            <span>Showing <?php echo (int) ($queue_history_offset + 1); ?>–<?php echo (int) min($queue_history_total, $queue_history_offset + $queue_history_per_page); ?> of <?php echo (int) $queue_history_total; ?> changes · Page <?php echo (int) $queue_history_page; ?> of <?php echo (int) $queue_history_pages; ?></span>
                            <div>
                                <?php if ($queue_history_page > 1): ?><a href="<?php echo esc_url(add_query_arg('queue_history_page', $queue_history_page - 1, $queue_history_url)); ?>">Previous</a><?php endif; ?>
                                <?php if ($queue_history_page < $queue_history_pages): ?><a href="<?php echo esc_url(add_query_arg('queue_history_page', $queue_history_page + 1, $queue_history_url)); ?>">Next</a><?php endif; ?>
                            </div>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </section>

            <?php if ($is_admin): ?>
                <section class="hcp-form-card">
                    <h3>Account Security</h3>
                    <div class="hcp-form-foot"><span>Send the standard WordPress password-reset email.</span><?php self::render_directory_action_form($id, 'reset_password', 'Send Password Reset'); ?></div>
                    <div class="hcp-form-foot"><span>Remove the agent account after safely returning assigned work to the queues.</span><?php self::render_directory_action_form($id, 'delete', 'Delete Agent', array(), 'hcp-small-button is-danger'); ?></div>
                </section>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Return the existing Support Agent directory records inside the viewer's
     * permitted team scope. This is a read-only projection of the existing
     * WordPress users, manager relationship table and product assignment data.
     */
    private static function team_directory_agents($manager_id = 0) {
        if (!class_exists('HC_Agent_Portal')) return array();
        $scope = self::agent_directory_scope();
        $directory = HC_Agent_Portal::get_agent_directory_data($scope);
        $agents = array_values(array_filter((array) ($directory['agents'] ?? array()), function ($agent) {
            return ($agent['role'] ?? 'agent') === 'agent';
        }));
        $manager_id = absint($manager_id);
        if ($manager_id) {
            $agents = array_values(array_filter($agents, function ($agent) use ($manager_id) {
                return absint($agent['manager_id'] ?? 0) === $manager_id;
            }));
        }
        return $agents;
    }

    private static function summarize_team_agents($agents) {
        $agent_count = count((array) $agents);
        $summary = array(
            'agents' => $agent_count,
            'online' => 0,
            'offline' => 0,
            'excluded_helpcenter' => 0,
            'excluded_hck' => 0,
            'helpcenter' => array(
                'active' => 0, 'capacity' => 0, 'measured' => 0, 'unknown' => 0,
                'resolved' => 0,
                'records' => array('available_agents'=>0,'unavailable_agents'=>0,'total'=>0,'active'=>0,'waiting'=>0,'resolved'=>0,'other'=>0,'capacity_utilization'=>null),
            ),
            'hck' => array(
                'active' => 0, 'capacity' => 0, 'measured' => 0, 'unknown' => 0,
                'resolved' => 0,
                'records' => array('available_agents'=>0,'unavailable_agents'=>0,'total'=>0,'active'=>0,'waiting'=>0,'resolved'=>0,'other'=>0,'capacity_utilization'=>null),
            ),
        );

        foreach ((array) $agents as $agent) {
            if (!empty($agent['online'])) $summary['online']++;
            else $summary['offline']++;
            if (!empty($agent['queue']['helpcenter']['excluded'])) $summary['excluded_helpcenter']++;
            if (!empty($agent['queue']['hck']['excluded'])) $summary['excluded_hck']++;

            foreach (array('helpcenter', 'hck') as $product) {
                $active_key = $product === 'helpcenter' ? 'helpcenter_active' : 'hck_active';
                $capacity_key = $product === 'helpcenter' ? 'helpcenter_capacity' : 'hck_capacity';
                $active = $agent[$active_key] ?? null;
                $capacity = $agent[$capacity_key] ?? null;
                if (is_numeric($active) && (float) $active >= 0 && (float) $active < PHP_INT_MAX) {
                    $summary[$product]['active'] += (int) $active;
                } else {
                    $summary[$product]['unknown']++;
                }
                if (is_numeric($capacity) && (int) $capacity >= 1 && (int) $capacity <= 500) {
                    $summary[$product]['capacity'] += (int) $capacity;
                    $summary[$product]['measured']++;
                } else {
                    $summary[$product]['unknown']++;
                }
                $summary[$product]['resolved'] += max(0, (int) ($agent['tickets'][$product]['resolved'] ?? 0));

                $records = $agent['tickets'][$product] ?? null;
                if (!is_array($records) || empty($records['available'])) {
                    $summary[$product]['records']['unavailable_agents']++;
                    continue;
                }
                $record_total = max(0, (int) ($records['total'] ?? 0));
                $record_active = max(0, (int) ($records['active'] ?? 0));
                $record_waiting = max(0, (int) ($records['waiting'] ?? 0));
                $record_resolved = max(0, (int) ($records['resolved'] ?? 0));
                $summary[$product]['records']['available_agents']++;
                $summary[$product]['records']['total'] += $record_total;
                $summary[$product]['records']['active'] += $record_active;
                $summary[$product]['records']['waiting'] += $record_waiting;
                $summary[$product]['records']['resolved'] += $record_resolved;
                $summary[$product]['records']['other'] += max(0, $record_total - $record_active - $record_waiting - $record_resolved);
            }
        }

        foreach (array('helpcenter', 'hck') as $product) {
            $record_stats = &$summary[$product]['records'];
            if ($agent_count > 0
                && $record_stats['available_agents'] === $agent_count
                && $summary[$product]['measured'] === $agent_count
                && $summary[$product]['capacity'] > 0) {
                $record_stats['capacity_utilization'] = round(
                    ($record_stats['active'] / $summary[$product]['capacity']) * 100,
                    1
                );
            }
            unset($record_stats);
        }

        return $summary;
    }

    private static function team_manager_rows($manager_filter = 0) {
        if (!class_exists('HC_Agent_Team_Management')) return array();
        $is_admin = current_user_can('manage_options');
        $viewer = wp_get_current_user();
        if (!$is_admin && (!$viewer || !in_array('hc_support_manager', (array) $viewer->roles, true))) return array();

        if ($is_admin) {
            $manager_options = HC_Agent_Team_Management::get_manager_options(0, true);
        } else {
            $manager_options = array(array(
                'id' => (int) $viewer->ID,
                'name' => (string) ($viewer->display_name ?: $viewer->user_login),
                'email' => (string) $viewer->user_email,
                'role' => 'manager',
            ));
            $manager_filter = (int) $viewer->ID;
        }

        $all_agents = self::team_directory_agents();
        $rows = array();
        foreach ($manager_options as $option) {
            $manager_id = absint($option['id'] ?? 0);
            if (!$manager_id || ($manager_filter && $manager_id !== absint($manager_filter))) continue;
            $members = array_values(array_filter($all_agents, function ($agent) use ($manager_id) {
                return absint($agent['manager_id'] ?? 0) === $manager_id;
            }));
            $rows[] = array(
                'manager' => $option,
                'agents' => $members,
                'summary' => self::summarize_team_agents($members),
            );
        }
        return $rows;
    }

    public static function render_team_managers() {
        if (!current_user_can('manage_options') && !(wp_get_current_user() && in_array('hc_support_manager', (array) wp_get_current_user()->roles, true))) {
            echo '<div class="hcp-notice hcp-notice-error" role="alert">A Support Manager or site administrator account is required.</div>';
            return;
        }
        $rows = self::team_manager_rows();

        echo self::user_flash('managers');
        if (current_user_can('manage_options')):
        ?>
        <section class="hcp-form-card hcp-manager-create-card">
            <div class="hcp-form-heading">
                <span class="hcp-form-icon"><i class="fa-solid fa-user-tie" aria-hidden="true"></i></span>
                <div><h3>Create a Support Manager</h3><p>Create a restricted Support Manager WordPress account. This does not grant administrator access.</p></div>
            </div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hcp-standard-form">
                <input type="hidden" name="action" value="hc_cp_create_manager">
                <?php wp_nonce_field('hc_cp_create_manager'); ?>
                <div class="hcp-form-grid">
                    <label><span>Manager full name</span><input type="text" name="name" maxlength="120" autocomplete="name" required></label>
                    <label><span>Work email address</span><input type="email" name="email" maxlength="190" autocomplete="email" required></label>
                    <label class="hcp-form-wide"><span>Login ID <small>Optional; generated from the email address when left blank.</small></span><input type="text" name="login" maxlength="60" autocomplete="off"></label>
                </div>
                <div class="hcp-form-foot">
                    <span><i class="fa-solid fa-envelope" aria-hidden="true"></i> WordPress sends a one-time account setup email.</span>
                    <button type="submit" class="hcp-primary-button"><i class="fa-solid fa-user-plus" aria-hidden="true"></i> Create Manager</button>
                </div>
            </form>
        </section>
        <?php endif; ?>
        <?php
        $visible_agents = array();
        foreach ($rows as $row) {
            $visible_agents = array_merge($visible_agents, (array) ($row['agents'] ?? array()));
        }
        $totals = self::summarize_team_agents($visible_agents);
        ?>
        <div class="hcp-team-summary-grid">
            <article><span>Teams shown</span><strong><?php echo count($rows); ?></strong><small>Existing managers and assigned administrator fallbacks</small></article>
            <article><span>Support agents</span><strong><?php echo (int) $totals['agents']; ?></strong><small>Direct reports in the visible scope</small></article>
            <article><span>Online now</span><strong><?php echo (int) $totals['online']; ?></strong><small>Based on current HelpCenter presence freshness</small></article>
            <article><span>Queue exclusions</span><strong><?php echo (int) ($totals['excluded_helpcenter'] + $totals['excluded_hck']); ?></strong><small>Product-specific exclusions counted separately</small></article>
        </div>

        <?php if (!$rows): ?>
            <section class="hcp-surface"><h3>No manager teams found</h3><p>Create a Support Manager account above, or assign a Support Agent to the administrator fallback.</p><?php if (current_user_can('manage_options')): ?><a class="hcp-primary-button" href="<?php echo esc_url(home_url('/control-panel/users-and-roles/')); ?>">Open Users &amp; Roles</a><?php endif; ?></section>
        <?php else: ?>
            <div class="hcp-manager-card-grid">
                <?php foreach ($rows as $row):
                    $manager = $row['manager'];
                    $summary = $row['summary'];
                    $manager_id = (int) $manager['id'];
                    $is_fallback = ($manager['role'] ?? '') === 'administrator';
                    $hc = $summary['helpcenter'];
                    $hck = $summary['hck'];
                    $hc_text = $hc['unknown'] ? 'Partial data' : $hc['active'] . ' / ' . $hc['capacity'];
                    $hck_text = $hck['unknown'] ? 'Partial data' : $hck['active'] . ' / ' . $hck['capacity'];
                ?>
                    <article class="hcp-manager-card">
                        <header>
                            <span class="hcp-manager-avatar"><i class="fa-solid fa-user-tie" aria-hidden="true"></i></span>
                            <div class="hcp-manager-identity"><strong><?php echo esc_html($manager['name']); ?></strong><small><?php echo esc_html($manager['email']); ?></small><span class="hcp-role-badge <?php echo $is_fallback ? '' : 'is-manager'; ?>"><?php echo $is_fallback ? 'Administrator fallback' : 'Support Manager'; ?></span></div>
                            <strong class="hcp-manager-agent-count"><?php echo (int) $summary['agents']; ?> agents</strong>
                        </header>
                        <div class="hcp-manager-metrics">
                            <div><span>Online</span><strong><?php echo (int) $summary['online']; ?> / <?php echo (int) $summary['agents']; ?></strong></div>
                            <div><span>HelpCenter active / capacity</span><strong><?php echo esc_html($hc_text); ?></strong></div>
                            <div><span>HCK active / capacity</span><strong><?php echo esc_html($hck_text); ?></strong></div>
                        </div>
                        <div class="hcp-manager-agent-list">
                            <?php if (!$row['agents']): ?><span>No direct reports assigned.</span><?php else: foreach ($row['agents'] as $agent): ?>
                                <a href="<?php echo esc_url(home_url('/control-panel/agent-directory/' . (int) $agent['id'] . '/')); ?>"><?php echo esc_html($agent['name']); ?></a>
                            <?php endforeach; endif; ?>
                        </div>
                        <footer>
                            <a class="hcp-small-button" href="<?php echo esc_url(home_url('/control-panel/teams-and-management/managers/' . $manager_id . '/')); ?>">Manager Profile</a>
                            <a class="hcp-text-link" href="<?php echo esc_url(home_url('/control-panel/teams-and-management/workload/?manager_id=' . $manager_id)); ?>">Manage Workload</a>
                            <a class="hcp-text-link" href="<?php echo esc_url(home_url('/control-panel/teams-and-management/performance/?manager_id=' . $manager_id)); ?>">View Team Performance</a>
                        </footer>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php
    }


    public static function render_team_manager_profile($manager_id) {
        $manager_id = absint($manager_id);
        $is_admin = current_user_can('manage_options');
        $viewer = wp_get_current_user();
        $manager = $manager_id ? get_userdata($manager_id) : false;
        $is_support_manager = $manager && in_array('hc_support_manager', (array) $manager->roles, true);
        $is_admin_fallback = $manager && user_can($manager, 'manage_options');
        if (!$manager || (!$is_support_manager && !$is_admin_fallback)
            || (!$is_admin && (!$is_support_manager || (int) $viewer->ID !== $manager_id))) {
            echo '<div class="hcp-notice hcp-notice-error" role="alert">This manager profile does not exist or is outside your team permissions.</div>';
            echo '<a class="hcp-home-link" href="' . esc_url(home_url('/control-panel/teams-and-management/managers/')) . '"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to Managers List</a>';
            return;
        }

        $agents = self::team_directory_agents($manager_id);
        $summary = self::summarize_team_agents($agents);
        $manager_options = $is_admin && class_exists('HC_Agent_Team_Management')
            ? HC_Agent_Team_Management::get_manager_options($manager_id, true)
            : array();
        $manager_name = (string) ($manager->display_name ?: $manager->user_login);
        $is_fallback = !$is_support_manager && $is_admin_fallback;
        $team_capacity = class_exists('HC_Agent_Team_Management') ? HC_Agent_Team_Management::get_manager_capacity_overrides($manager_id) : array('helpcenter'=>'','hck'=>'');
        $global_hc_capacity = max(1, min(500, absint(HC_Core::get_setting('hc_ai_support_default_workload_capacity', '1')) ?: 1));
        $global_hck_capacity = max(1, min(500, absint(function_exists('hck_get_setting') ? hck_get_setting('hck_default_agent_capacity', '15') : '15') ?: 15));

        echo self::user_flash('managers');
        ?>
        <div class="hcp-manager-profile-toolbar">
            <a class="hcp-home-link" href="<?php echo esc_url(home_url('/control-panel/teams-and-management/managers/')); ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Managers List</a>
            <div class="hcp-manager-profile-actions">
                <a class="hcp-small-button" href="<?php echo esc_url(home_url('/control-panel/teams-and-management/performance/?manager_id=' . $manager_id)); ?>">Team Performance</a>
                <a class="hcp-small-button" href="<?php echo esc_url(home_url('/control-panel/teams-and-management/workload/?manager_id=' . $manager_id)); ?>">Team Workload</a>
            </div>
        </div>
        <section class="hcp-surface hcp-manager-profile-card">
            <div class="hcp-section-heading">
                <div><span class="hcp-kicker">MANAGER PROFILE</span><h3><?php echo esc_html($manager_name); ?></h3>
                    <p><?php echo esc_html($manager->user_email); ?> · <?php echo $is_fallback ? 'Administrator fallback' : 'Support Manager'; ?></p></div>
                <span class="hcp-role-badge <?php echo $is_fallback ? '' : 'is-manager'; ?>"><?php echo $is_fallback ? 'Administrator fallback' : 'Support Manager'; ?></span>
            </div>
            <div class="hcp-team-summary-grid">
                <article><span>Direct reports</span><strong><?php echo (int) $summary['agents']; ?></strong><small>Current assigned Support Agents</small></article>
                <article><span>Online now</span><strong><?php echo (int) $summary['online']; ?></strong><small>Fresh HelpCenter presence</small></article>
                <article><span>HelpCenter active</span><strong><?php echo (int) $summary['helpcenter']['active']; ?></strong><small><?php echo $summary['helpcenter']['unknown'] ? 'Some data unavailable' : 'Conversation workload'; ?></small></article>
                <article><span>HCK active</span><strong><?php echo (int) $summary['hck']['active']; ?></strong><small><?php echo $summary['hck']['unknown'] ? 'Some data unavailable' : 'Ticket workload'; ?></small></article>
            </div>
        </section>
        <?php if ($is_admin && $is_support_manager): ?>
        <section class="hcp-surface hcp-manager-edit-card">
            <div class="hcp-section-heading"><div><h3>Manager details</h3><p>Update the manager’s display name and work email. The WordPress login ID and Support Manager role are kept unchanged.</p></div></div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hcp-standard-form">
                <input type="hidden" name="action" value="hc_cp_update_manager_profile">
                <input type="hidden" name="manager_id" value="<?php echo $manager_id; ?>">
                <?php wp_nonce_field('hc_cp_update_manager_profile'); ?>
                <div class="hcp-form-grid">
                    <label><span>Manager full name</span><input type="text" name="display_name" maxlength="120" value="<?php echo esc_attr($manager->display_name); ?>" autocomplete="name" required></label>
                    <label><span>Work email address</span><input type="email" name="user_email" maxlength="100" value="<?php echo esc_attr($manager->user_email); ?>" autocomplete="email" required></label>
                </div>
                <p class="hcp-form-note">Email changes are handled by WordPress. Use Users &amp; Roles to change the manager’s support role or transfer their team.</p>
                <button type="submit" class="hcp-primary-button"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save Manager Details</button>
            </form>
        </section>
        <?php endif; ?>
        <section class="hcp-surface hcp-team-capacity-panel">
            <div class="hcp-section-heading"><div><h3>Team capacity defaults</h3><p>These limits apply to agents without an individual override. Leave a field blank to inherit the global default.</p></div></div>
            <div class="hcp-form-grid">
                <article><strong>HelpCenter conversations</strong><p>Current team setting: <?php echo $team_capacity['helpcenter'] !== '' ? (int) $team_capacity['helpcenter'] : 'Inherit global (' . $global_hc_capacity . ')'; ?></p></article>
                <article><strong>HCK Tickets</strong><p>Current team setting: <?php echo $team_capacity['hck'] !== '' ? (int) $team_capacity['hck'] : 'Inherit global (' . $global_hck_capacity . ')'; ?></p></article>
            </div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hcp-standard-form hcp-team-capacity-form">
                <input type="hidden" name="action" value="hc_cp_team_capacity_save"><input type="hidden" name="manager_id" value="<?php echo $manager_id; ?>">
                <?php wp_nonce_field('hc_cp_team_capacity_save'); ?>
                <div class="hcp-form-grid">
                    <label><span>HelpCenter team default</span><input type="number" name="helpcenter_capacity" min="1" max="500" step="1" value="<?php echo esc_attr($team_capacity['helpcenter']); ?>" placeholder="Inherit global default"></label>
                    <label><span>HCK Ticket team default</span><input type="number" name="hck_capacity" min="1" max="500" step="1" value="<?php echo esc_attr($team_capacity['hck']); ?>" placeholder="Inherit global default"></label>
                </div>
                <p class="hcp-form-note">Precedence: individual agent override, then this manager/team default, then the global product default. HelpCenter and HCK are independent.</p>
                <button type="submit" class="hcp-primary-button"><i class="fa-solid fa-sliders" aria-hidden="true"></i> Save Team Defaults</button>
            </form>
        </section>
        <section class="hcp-surface">
            <div class="hcp-section-heading"><div><h3>Assigned Support Agents</h3><p>Moving an agent changes only the manager relationship. Existing HelpCenter conversations and HCK Tickets stay with their current owners.</p></div><strong><?php echo count($agents); ?> agent<?php echo count($agents) === 1 ? '' : 's'; ?></strong></div>
            <?php if (!$agents): ?>
                <p class="hcp-empty-state">This manager has no direct reports. The team can be assigned here when agents are created or transferred.</p>
            <?php elseif ($is_admin): ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hcp-team-transfer-form">
                    <input type="hidden" name="action" value="hc_cp_transfer_team_agents">
                    <input type="hidden" name="source_manager_id" value="<?php echo $manager_id; ?>">
                    <?php wp_nonce_field('hc_cp_transfer_team_agents'); ?>
                    <div class="hcp-table-wrap"><table class="hcp-team-table">
                        <thead><tr><th>Select</th><th>Agent</th><th>Availability</th><th>HelpCenter active / capacity</th><th>HCK active / capacity</th></tr></thead>
                        <tbody>
                        <?php foreach ($agents as $agent):
                            $agent_id = (int) $agent['id'];
                            $hc_active = is_numeric($agent['helpcenter_active'] ?? null) ? (int) $agent['helpcenter_active'] : null;
                            $hc_capacity = is_numeric($agent['helpcenter_capacity'] ?? null) ? (int) $agent['helpcenter_capacity'] : null;
                            $hck_active = is_numeric($agent['hck_active'] ?? null) ? (int) $agent['hck_active'] : null;
                            $hck_capacity = is_numeric($agent['hck_capacity'] ?? null) ? (int) $agent['hck_capacity'] : null;
                        ?>
                            <tr>
                                <td><input type="checkbox" name="agent_ids[]" value="<?php echo $agent_id; ?>" aria-label="Select <?php echo esc_attr($agent['name']); ?>"></td>
                                <td><a href="<?php echo esc_url(home_url('/control-panel/agent-directory/' . $agent_id . '/')); ?>"><strong><?php echo esc_html($agent['name']); ?></strong></a><small><?php echo esc_html($agent['email']); ?></small></td>
                                <td><span class="hcp-presence-pill <?php echo !empty($agent['online']) ? 'is-online' : 'is-offline'; ?>"><?php echo !empty($agent['online']) ? 'Online' : 'Offline'; ?></span></td>
                                <td><?php echo $hc_active === null ? 'Unavailable' : $hc_active; ?> / <?php echo $hc_capacity === null ? 'Unavailable' : $hc_capacity; ?></td>
                                <td><?php echo $hck_active === null ? 'Unavailable' : $hck_active; ?> / <?php echo $hck_capacity === null ? 'Unavailable' : $hck_capacity; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table></div>
                    <div class="hcp-form-grid hcp-team-transfer-controls">
                        <label><span>Move selected agent(s) to</span><select name="manager_id" required <?php disabled(!$manager_options); ?>>
                            <option value="">Choose a destination manager</option>
                            <?php foreach ($manager_options as $option): ?><option value="<?php echo (int) $option['id']; ?>"><?php echo esc_html($option['name']); ?><?php echo ($option['role'] ?? '') === 'administrator' ? ' · Administrator fallback' : ''; ?></option><?php endforeach; ?>
                        </select></label>
                        <div><button type="submit" class="hcp-primary-button" <?php disabled(!$manager_options); ?>><i class="fa-solid fa-people-arrows-left-right" aria-hidden="true"></i> Move Selected Agents</button></div>
                    </div>
                    <?php if (!$manager_options): ?><p class="hcp-form-note">There is no other active manager or administrator available as a destination.</p><?php endif; ?>
                </form>
            <?php else: ?>
                <div class="hcp-table-wrap"><table class="hcp-team-table">
                    <thead><tr><th>Agent</th><th>Availability</th><th>HelpCenter active / capacity</th><th>HCK active / capacity</th></tr></thead><tbody>
                    <?php foreach ($agents as $agent): ?>
                        <tr>
                            <td><a href="<?php echo esc_url(home_url('/control-panel/agent-directory/' . (int) $agent['id'] . '/')); ?>"><strong><?php echo esc_html($agent['name']); ?></strong></a><small><?php echo esc_html($agent['email']); ?></small></td>
                            <td><?php echo !empty($agent['online']) ? 'Online' : 'Offline'; ?></td>
                            <td><?php echo is_numeric($agent['helpcenter_active'] ?? null) ? (int) $agent['helpcenter_active'] : 'Unavailable'; ?> / <?php echo is_numeric($agent['helpcenter_capacity'] ?? null) ? (int) $agent['helpcenter_capacity'] : 'Unavailable'; ?></td>
                            <td><?php echo is_numeric($agent['hck_active'] ?? null) ? (int) $agent['hck_active'] : 'Unavailable'; ?> / <?php echo is_numeric($agent['hck_capacity'] ?? null) ? (int) $agent['hck_capacity'] : 'Unavailable'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody></table></div>
            <?php endif; ?>
        </section>
        <?php if ($is_admin && $is_support_manager): ?>
            <section class="hcp-surface hcp-manager-delete-panel">
                <h3>Manager account</h3>
                <?php if ($agents): ?>
                    <p>This manager cannot be deleted while any direct reports remain. Move every agent to another manager first.</p>
                <?php else: ?>
                    <p>No direct reports remain. You can now remove this Support Manager account.</p>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <input type="hidden" name="action" value="hc_cp_delete_manager"><input type="hidden" name="manager_id" value="<?php echo $manager_id; ?>">
                        <?php wp_nonce_field('hc_cp_delete_manager'); ?>
                        <button type="submit" class="hcp-small-button" onclick="return confirm('Delete this Support Manager account? This is allowed only because the team is empty.');"><i class="fa-solid fa-user-xmark" aria-hidden="true"></i> Delete Empty Manager</button>
                    </form>
                <?php endif; ?>
            </section>
        <?php endif; ?>
        <?php
    }

    public static function render_team_performance() {
        if (!current_user_can('manage_options') && !(wp_get_current_user() && in_array('hc_support_manager', (array) wp_get_current_user()->roles, true))) {
            echo '<div class="hcp-notice hcp-notice-error" role="alert">A Support Manager or site administrator account is required.</div>';
            return;
        }
        $is_admin = current_user_can('manage_options');
        $selected_manager = $is_admin ? absint($_GET['manager_id'] ?? 0) : get_current_user_id();
        $rows = self::team_manager_rows($selected_manager);
        $manager_options = $is_admin && class_exists('HC_Agent_Team_Management')
            ? HC_Agent_Team_Management::get_manager_options(0, true)
            : array();
        ?>
        <?php if ($is_admin): ?>
            <form method="get" action="<?php echo esc_url(home_url('/control-panel/teams-and-management/performance/')); ?>" class="hcp-team-filter">
                <label><span>Team</span><select name="manager_id"><option value="">All teams</option><?php foreach ($manager_options as $option): ?><option value="<?php echo (int) $option['id']; ?>" <?php selected($selected_manager, (int) $option['id']); ?>><?php echo esc_html($option['name']); ?><?php echo ($option['role'] ?? '') === 'administrator' ? ' · Administrator fallback' : ''; ?></option><?php endforeach; ?></select></label>
                <button type="submit" class="hcp-small-button">Apply Filter</button>
            </form>
        <?php endif; ?>
        <section class="hcp-surface">
            <div class="hcp-section-heading">
                <div>
                    <h3>Team workload and outcomes</h3>
                    <p>Assigned-record counts reflect the records currently assigned to each team, across all statuses. Active, waiting and resolved are status groups, not time-period performance or quality scores. Capacity utilisation is shown only when record and capacity data are verified for every agent in that team.</p>
                </div>
            </div>
            <?php if (!$rows): ?><p class="hcp-empty-state">No teams match this filter.</p><?php else: ?>
                <div class="hcp-table-wrap">
                    <table class="hcp-team-table hcp-performance-table">
                        <thead>
                            <tr><th>Team</th><th>Staffing</th><th>HelpCenter records</th><th>HelpCenter capacity use</th><th>HCK Ticket records</th><th>HCK capacity use</th><th>Queue exclusions</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($rows as $row):
                            $m = $row['manager']; $s = $row['summary'];
                            $hc = $s['helpcenter']['records']; $hck = $s['hck']['records'];
                            $hc_complete = $s['agents'] > 0 && $hc['available_agents'] === $s['agents'];
                            $hck_complete = $s['agents'] > 0 && $hck['available_agents'] === $s['agents'];
                        ?>
                            <tr>
                                <td>
                                    <a href="<?php echo esc_url(home_url('/control-panel/teams-and-management/managers/' . (int) $m['id'] . '/')); ?>"><strong><?php echo esc_html($m['name']); ?></strong></a>
                                    <small><?php echo ($m['role'] ?? '') === 'administrator' ? 'Administrator fallback' : 'Support Manager'; ?></small>
                                </td>
                                <td><strong><?php echo (int) $s['online']; ?> / <?php echo (int) $s['agents']; ?> online</strong><small><?php echo (int) $s['offline']; ?> offline</small></td>
                                <td>
                                    <?php if ($hc_complete): ?>
                                        <strong>Active <?php echo (int) $hc['active']; ?> · Waiting <?php echo (int) $hc['waiting']; ?></strong>
                                        <small>Resolved <?php echo (int) $hc['resolved']; ?> · Total <?php echo (int) $hc['total']; ?></small>
                                        <?php if ($hc['other']): ?><small>Other statuses <?php echo (int) $hc['other']; ?></small><?php endif; ?>
                                    <?php else: ?>
                                        <strong>Partially unavailable</strong><small>Records verified for <?php echo (int) $hc['available_agents']; ?> / <?php echo (int) $s['agents']; ?> agents</small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($hc['capacity_utilization'] !== null): ?>
                                        <strong><?php echo esc_html(number_format_i18n($hc['capacity_utilization'], 1)); ?>%</strong><small><?php echo (int) $hc['active']; ?> active / <?php echo (int) $s['helpcenter']['capacity']; ?> capacity</small>
                                    <?php else: ?>
                                        <strong>Unavailable</strong><small>Verified capacity for <?php echo (int) $s['helpcenter']['measured']; ?> / <?php echo (int) $s['agents']; ?> agents</small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($hck_complete): ?>
                                        <strong>Active <?php echo (int) $hck['active']; ?> · Waiting <?php echo (int) $hck['waiting']; ?></strong>
                                        <small>Resolved <?php echo (int) $hck['resolved']; ?> · Total <?php echo (int) $hck['total']; ?></small>
                                        <?php if ($hck['other']): ?><small>Other statuses <?php echo (int) $hck['other']; ?></small><?php endif; ?>
                                    <?php else: ?>
                                        <strong>Partially unavailable</strong><small>Records verified for <?php echo (int) $hck['available_agents']; ?> / <?php echo (int) $s['agents']; ?> agents</small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($hck['capacity_utilization'] !== null): ?>
                                        <strong><?php echo esc_html(number_format_i18n($hck['capacity_utilization'], 1)); ?>%</strong><small><?php echo (int) $hck['active']; ?> active / <?php echo (int) $s['hck']['capacity']; ?> capacity</small>
                                    <?php else: ?>
                                        <strong>Unavailable</strong><small>Verified capacity for <?php echo (int) $s['hck']['measured']; ?> / <?php echo (int) $s['agents']; ?> agents</small>
                                    <?php endif; ?>
                                </td>
                                <td>HelpCenter: <?php echo (int) $s['excluded_helpcenter']; ?><br>HCK: <?php echo (int) $s['excluded_hck']; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
        <?php
    }

    public static function render_team_workload() {
        if (!current_user_can('manage_options') && !(wp_get_current_user() && in_array('hc_support_manager', (array) wp_get_current_user()->roles, true))) {
            echo '<div class="hcp-notice hcp-notice-error" role="alert">A Support Manager or site administrator account is required.</div>';
            return;
        }
        $is_admin = current_user_can('manage_options');
        $manager_id = $is_admin ? absint($_GET['manager_id'] ?? 0) : get_current_user_id();
        $query = isset($_GET['q']) ? sanitize_text_field(wp_unslash($_GET['q'])) : '';
        $agents = self::team_directory_agents($manager_id);
        if ($query !== '') {
            $agents = array_values(array_filter($agents, function ($agent) use ($query) {
                return stripos((string) ($agent['name'] ?? '') . ' ' . (string) ($agent['email'] ?? '') . ' ' . (string) ($agent['login'] ?? ''), $query) !== false;
            }));
        }
        $manager_options = $is_admin && class_exists('HC_Agent_Team_Management')
            ? HC_Agent_Team_Management::get_manager_options(0, true)
            : array();
        ?>
        <?php if ($is_admin): ?>
            <form method="get" action="<?php echo esc_url(home_url('/control-panel/teams-and-management/workload/')); ?>" class="hcp-team-filter">
                <label><span>Team</span><select name="manager_id"><option value="">All teams</option><?php foreach ($manager_options as $option): ?><option value="<?php echo (int) $option['id']; ?>" <?php selected($manager_id, (int) $option['id']); ?>><?php echo esc_html($option['name']); ?><?php echo ($option['role'] ?? '') === 'administrator' ? ' · Administrator fallback' : ''; ?></option><?php endforeach; ?></select></label>
                <label><span>Search agents</span><input type="search" name="q" value="<?php echo esc_attr($query); ?>" placeholder="Name or email"></label>
                <button type="submit" class="hcp-small-button">Apply Filter</button>
            </form>
        <?php else: ?>
            <form method="get" action="<?php echo esc_url(home_url('/control-panel/teams-and-management/workload/')); ?>" class="hcp-team-filter">
                <label><span>Search agents</span><input type="search" name="q" value="<?php echo esc_attr($query); ?>" placeholder="Name or email"></label>
                <button type="submit" class="hcp-small-button">Search</button>
            </form>
        <?php endif; ?>
        <section class="hcp-surface">
            <div class="hcp-section-heading"><div><h3>Independent product limits</h3><p>Save HelpCenter conversation capacity and HCK Ticket capacity separately. Changing one never updates the other.</p></div><a class="hcp-text-link" href="<?php echo esc_url(home_url('/control-panel/agent-directory/')); ?>">Open Agent Directory</a></div>
            <?php if (!$agents): ?><p class="hcp-empty-state">No agents match this team or search.</p><?php else: ?>
                <div class="hcp-table-wrap">
                    <table class="hcp-team-table hcp-workload-table">
                        <thead><tr><th>Agent</th><th>Availability</th><th>HelpCenter workload</th><th>HelpCenter limit</th><th>HCK workload</th><th>HCK limit</th><th>Actions</th></tr></thead>
                        <tbody>
                        <?php foreach ($agents as $agent):
                            $id = (int) $agent['id'];
                            $hc_active = is_numeric($agent['helpcenter_active'] ?? null) ? (int) $agent['helpcenter_active'] : null;
                            $hc_capacity = is_numeric($agent['helpcenter_capacity'] ?? null) ? (int) $agent['helpcenter_capacity'] : null;
                            $hck_active = is_numeric($agent['hck_active'] ?? null) ? (int) $agent['hck_active'] : null;
                            $hck_capacity = is_numeric($agent['hck_capacity'] ?? null) ? (int) $agent['hck_capacity'] : null;
                            $hc_source = function_exists('hck_get_agent_capacity_source') ? hck_get_agent_capacity_source($id, 'helpcenter') : 'global';
                            $hck_source = function_exists('hck_get_agent_capacity_source') ? hck_get_agent_capacity_source($id, 'hck') : 'global';
                            $source_labels = array('individual'=>'Individual','team'=>'Team default','global'=>'Global default','unavailable'=>'Unavailable');
                        ?>
                            <tr>
                                <td><a href="<?php echo esc_url(home_url('/control-panel/agent-directory/' . $id . '/')); ?>"><strong><?php echo esc_html($agent['name']); ?></strong></a><small><?php echo esc_html($agent['email']); ?></small></td>
                                <td><span class="hcp-presence-pill <?php echo !empty($agent['online']) ? 'is-online' : 'is-offline'; ?>"><?php echo !empty($agent['online']) ? 'Online' : 'Offline'; ?></span></td>
                                <td><?php echo $hc_active === null ? 'Unavailable' : $hc_active; ?></td>
                                <td>
                                    <?php if ($hc_capacity === null): ?><span class="hcp-capacity-unavailable">Unavailable · not changed</span><?php else: ?>
                                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hcp-inline-capacity-form">
                                            <input type="hidden" name="action" value="hc_cp_agent_action"><input type="hidden" name="agent_id" value="<?php echo $id; ?>"><input type="hidden" name="task" value="capacity"><?php wp_nonce_field('hc_cp_agent_action'); ?>
                                            <input type="number" name="capacity" min="1" max="500" step="1" value="<?php echo $hc_capacity; ?>" required aria-label="HelpCenter capacity for <?php echo esc_attr($agent['name']); ?>">
                                            <button type="submit" class="hcp-small-button">Save</button>
                                        </form>
                                        <small>Source: <?php echo esc_html($source_labels[$hc_source] ?? 'Unavailable'); ?></small>
                                        <?php if ($hc_source === 'individual') self::render_directory_action_form($id, 'reset_capacity', 'Reset'); ?>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $hck_active === null ? 'Unavailable' : $hck_active; ?></td>
                                <td>
                                    <?php if ($hck_capacity === null): ?><span class="hcp-capacity-unavailable">Unavailable · not changed</span><?php else: ?>
                                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hcp-inline-capacity-form">
                                            <input type="hidden" name="action" value="hc_cp_agent_action"><input type="hidden" name="agent_id" value="<?php echo $id; ?>"><input type="hidden" name="task" value="hck_capacity"><?php wp_nonce_field('hc_cp_agent_action'); ?>
                                            <input type="number" name="capacity" min="1" max="500" step="1" value="<?php echo $hck_capacity; ?>" required aria-label="HCK Ticket capacity for <?php echo esc_attr($agent['name']); ?>">
                                            <button type="submit" class="hcp-small-button">Save</button>
                                        </form>
                                        <small>Source: <?php echo esc_html($source_labels[$hck_source] ?? 'Unavailable'); ?></small>
                                        <?php if ($hck_source === 'individual') self::render_directory_action_form($id, 'reset_hck_capacity', 'Reset'); ?>
                                    <?php endif; ?>
                                </td>
                                <td><a class="hcp-text-link" href="<?php echo esc_url(home_url('/control-panel/agent-directory/' . $id . '/')); ?>">Manage agent</a><?php if (!empty($agent['queue']['helpcenter']['excluded']) || !empty($agent['queue']['hck']['excluded'])): ?><small class="hcp-workload-excluded">Queue excluded: <?php echo !empty($agent['queue']['helpcenter']['excluded']) ? 'HelpCenter ' : ''; ?><?php echo !empty($agent['queue']['hck']['excluded']) ? 'HCK' : ''; ?></small><?php endif; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
        <?php
    }

    private static function control_panel_write_setting_values($helpcenter_values = array(), $hck_values = array(), $option_values = array()) {
        global $wpdb;
        $helpcenter_values = is_array($helpcenter_values) ? $helpcenter_values : array();
        $hck_values = is_array($hck_values) ? $hck_values : array();
        $option_values = is_array($option_values) ? $option_values : array();
        $tables = array();
        if ($helpcenter_values) $tables['helpcenter'] = $wpdb->prefix . 'hc_settings';
        if ($hck_values) $tables['hck'] = $wpdb->prefix . 'hck_ticket_settings';
        if ($option_values) $tables['options'] = $wpdb->options;
        if (!$tables) return true;

        foreach ($tables as $label => $table) {
            $wpdb->last_error = '';
            $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
            if (!empty($wpdb->last_error) || $found !== $table) {
                return new WP_Error('settings_store_unavailable', ucfirst($label) . ' settings storage is unavailable. No settings were changed.');
            }
            $wpdb->last_error = '';
            $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $table));
            $engine = is_object($status) ? strtolower((string) ($status->Engine ?? '')) : '';
            if (!empty($wpdb->last_error) || $engine !== 'innodb') {
                error_log('[Control Panel] Settings save requires InnoDB for ' . $table . '; engine=' . ($engine ?: 'unknown'));
                return new WP_Error('settings_store_not_transactional', ucfirst($label) . ' settings storage must use InnoDB before these settings can be saved safely.');
            }
        }

        if ($wpdb->query('START TRANSACTION') === false) {
            return new WP_Error('settings_transaction_failed', 'The settings save could not start a database transaction. No settings were changed.');
        }

        $write_group = function ($table, $values) use ($wpdb) {
            foreach ($values as $raw_key => $raw_value) {
                $key = sanitize_key($raw_key);
                if ($key === '') return new WP_Error('invalid_setting_key', 'A settings field had an invalid key.');
                $value = (string) $raw_value;
                $wpdb->last_error = '';
                $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE setting_key=%s LIMIT 1", $key));
                if (!empty($wpdb->last_error)) return new WP_Error('settings_read_failed', 'An existing setting could not be read. No settings were changed.');
                if ($exists) {
                    $saved = $wpdb->update($table, array('setting_value' => $value), array('setting_key' => $key), array('%s'), array('%s'));
                } else {
                    $saved = $wpdb->insert($table, array('setting_key' => $key, 'setting_value' => $value), array('%s', '%s'));
                }
                if ($saved === false) return new WP_Error('settings_write_failed', 'A setting could not be saved. No settings were accepted.');
                $wpdb->last_error = '';
                $verified = $wpdb->get_var($wpdb->prepare("SELECT setting_value FROM {$table} WHERE setting_key=%s LIMIT 1", $key));
                if (!empty($wpdb->last_error) || $verified === null || (string) $verified !== $value) {
                    return new WP_Error('settings_verify_failed', 'A saved setting could not be verified. No settings were accepted.');
                }
            }
            return true;
        };

        $write_option_group = function ($table, $values) use ($wpdb) {
            foreach ($values as $raw_key => $raw_value) {
                $key = sanitize_key($raw_key);
                if ($key === '' || !is_scalar($raw_value)) {
                    return new WP_Error('invalid_option_key', 'A WordPress option field had an invalid key or value.');
                }
                $value = (string) $raw_value;
                $wpdb->last_error = '';
                $option_id = $wpdb->get_var($wpdb->prepare("SELECT option_id FROM {$table} WHERE option_name=%s LIMIT 1", $key));
                if (!empty($wpdb->last_error)) {
                    return new WP_Error('option_read_failed', 'An existing WordPress option could not be read.');
                }
                if ($option_id) {
                    $saved = $wpdb->update($table, array('option_value' => $value), array('option_name' => $key), array('%s'), array('%s'));
                } else {
                    $saved = $wpdb->insert($table, array(
                        'option_name' => $key,
                        'option_value' => $value,
                        'autoload' => 'yes',
                    ), array('%s', '%s', '%s'));
                }
                if ($saved === false) {
                    return new WP_Error('option_write_failed', 'A WordPress option could not be saved.');
                }
                $wpdb->last_error = '';
                $verified = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$table} WHERE option_name=%s LIMIT 1", $key));
                if (!empty($wpdb->last_error) || $verified === null || (string) $verified !== $value) {
                    return new WP_Error('option_verify_failed', 'A WordPress option save could not be verified.');
                }
            }
            return true;
        };

        if ($helpcenter_values) {
            $result = $write_group($tables['helpcenter'], $helpcenter_values);
            if (is_wp_error($result)) {
                $wpdb->query('ROLLBACK');
                return $result;
            }
        }
        if ($hck_values) {
            $result = $write_group($tables['hck'], $hck_values);
            if (is_wp_error($result)) {
                $wpdb->query('ROLLBACK');
                return $result;
            }
        }
        if ($option_values) {
            $result = $write_option_group($tables['options'], $option_values);
            if (is_wp_error($result)) {
                $wpdb->query('ROLLBACK');
                return $result;
            }
        }
        if ($wpdb->query('COMMIT') === false) {
            error_log('[Control Panel] Settings transaction commit could not be confirmed: ' . $wpdb->last_error);
            $wpdb->query('ROLLBACK');
            return new WP_Error('settings_commit_failed', 'The database could not confirm the settings save. Reload and verify the values before retrying.');
        }

        foreach (array_keys($hck_values) as $key) {
            wp_cache_delete('hck_setting_' . sanitize_key($key), 'hck');
        }
        if ($option_values) {
            foreach (array_keys($option_values) as $key) {
                wp_cache_delete(sanitize_key($key), 'options');
            }
            wp_cache_delete('alloptions', 'options');
            wp_cache_delete('notoptions', 'options');
        }
        return true;
    }

    private static function settings_post_value($key, $default = '') {
        if (!isset($_POST[$key])) return $default;
        if (!is_scalar($_POST[$key])) return '';
        return wp_unslash($_POST[$key]);
    }

    private static function settings_post_checkbox($key) {
        return isset($_POST[$key]) && is_scalar($_POST[$key]) && (string) wp_unslash($_POST[$key]) === '1' ? '1' : '0';
    }

    public static function handle_settings_save() {
        if (!is_user_logged_in() || !current_user_can('manage_options')) {
            wp_die('<h1>Administrator access required</h1><p>Only a site administrator can change Control Panel settings.</p>', 'Administrator access required', array('response' => 403));
        }

        $section_raw = isset($_POST['settings_section']) && is_scalar($_POST['settings_section'])
            ? wp_unslash($_POST['settings_section']) : '';
        $section = sanitize_key($section_raw);
        $editable_sections = array('general', 'assignment', 'notifications', 'security', 'advanced');
        if (!in_array($section, $editable_sections, true)) {
            wp_die('<h1>Invalid settings section</h1><p>This Control Panel section does not accept settings changes.</p>', 'Invalid settings section', array('response' => 400));
        }
        check_admin_referer('hc_cp_settings_save_' . $section);

        $helpcenter = array();
        $hck = array();
        $options = array();
        $success_message = 'Settings saved and verified.';

        if ($section === 'general') {
            $site_title = sanitize_text_field(self::settings_post_value('hck_site_title'));
            $primary_color = sanitize_hex_color(self::settings_post_value('hck_primary_color'));
            $poll_seconds = absint(self::settings_post_value('hc_ai_support_poll_seconds', 2));
            if ($site_title === '' || strlen($site_title) > 120 || !$primary_color || $poll_seconds < 1 || $poll_seconds > 3) {
                self::set_flash('settings-general', 'error', 'Enter a site title, a valid HEX colour and a fallback polling interval from 1 to 3 seconds.');
                self::redirect('settings/general');
            }
            $hck['hck_site_title'] = $site_title;
            $hck['hck_primary_color'] = $primary_color;
            $helpcenter['hc_ai_support_show_ai_history'] = self::settings_post_checkbox('hc_ai_support_show_ai_history');
            $helpcenter['hc_ai_support_poll_seconds'] = (string) $poll_seconds;
            $success_message = 'General support settings saved. HelpCenter and HCK display settings remain in their own stores.';
        } elseif ($section === 'assignment') {
            $strategy = sanitize_key(self::settings_post_value('strategy'));
            $queue_aging = self::settings_post_checkbox('queue_aging_enabled');
            $queue_interval = absint(self::settings_post_value('queue_aging_interval_minutes', 30));
            $cooldown = absint(self::settings_post_value('cooldown_minutes', 7));
            $handoff_timeout = absint(self::settings_post_value('handoff_timeout_minutes', 5));
            $default_capacity = absint(self::settings_post_value('default_workload_capacity', 1));
            $hck_default_capacity = absint(self::settings_post_value('hck_default_ticket_capacity', 15));
            $hc_auto = self::settings_post_checkbox('helpcenter_auto_assign');
            $hck_auto = self::settings_post_checkbox('hck_auto_assign');
            $handoff_policy = sanitize_key(self::settings_post_value('handoff_policy', 'timeout'));
            if (!in_array($strategy, array('lowest_count', 'capacity_balanced', 'capacity_performance'), true)
                || !in_array($queue_aging, array('0', '1'), true)
                || $queue_interval < 1 || $queue_interval > 1440
                || $cooldown > 240
                || $handoff_timeout < 1 || $handoff_timeout > 60
                || $default_capacity < 1 || $default_capacity > 500
                || $hck_default_capacity < 1 || $hck_default_capacity > 500
                || !in_array($handoff_policy, array('timeout', 'wait_assignment'), true)) {
                self::set_flash('settings-assignment', 'error', 'Check the routing strategy, queue-aging interval, cooldown, handoff policy and default capacity values. No settings were changed.');
                self::redirect('settings/assignment');
            }
            $helpcenter = array(
                'hc_ai_support_assignment_strategy' => $strategy,
                'hc_ai_support_queue_aging_enabled' => $queue_aging,
                'hc_ai_support_queue_aging_interval_minutes' => (string) $queue_interval,
                'hc_ai_support_assignment_interval_minutes' => (string) $cooldown,
                'hc_ai_support_handoff_timeout_minutes' => (string) $handoff_timeout,
                'hc_ai_support_handoff_policy' => $handoff_policy,
                'hc_ai_support_default_workload_capacity' => (string) $default_capacity,
                'hc_ai_support_auto_assign_enabled' => $hc_auto,
            );
            $hck = array('hck_auto_assign_enabled' => $hck_auto, 'hck_default_agent_capacity' => (string) $hck_default_capacity);
            $success_message = 'HelpCenter and HCK assignment policies saved independently.';
        } elseif ($section === 'notifications') {
            $sound = sanitize_key(self::settings_post_value('hc_ai_support_alert_sound', 'urgent'));
            $volume = (float) self::settings_post_value('hc_ai_support_alert_volume', '0.9');
            $recipients_raw = sanitize_text_field(self::settings_post_value('hc_ai_escalation_recipients', ''));
            $recipients = array_values(array_filter(array_map('trim', preg_split('/[,;]+/', $recipients_raw)), 'strlen'));
            $invalid_recipients = array_values(array_filter($recipients, function ($email) { return !is_email($email); }));
            $support_email = sanitize_email(self::settings_post_value('hck_support_email'));
            if (!in_array($sound, array('urgent', 'bell', 'classic', 'digital', 'chime', 'soft'), true)
                || !is_finite($volume) || $volume < 0.2 || $volume > 1
                || $invalid_recipients
                || !is_email($support_email)) {
                self::set_flash('settings-notifications', 'error', 'Choose a supported notification sound, a volume from 0.2 to 1.0, valid notification recipients and a valid HCK support email. No settings were changed.');
                self::redirect('settings/notifications');
            }
            $helpcenter = array(
                'hc_ai_support_notifications_enabled' => self::settings_post_checkbox('hc_ai_support_notifications_enabled'),
                'hc_ai_support_browser_notifications' => self::settings_post_checkbox('hc_ai_support_browser_notifications'),
                'hc_ai_support_alert_sound' => $sound,
                'hc_ai_support_alert_volume' => number_format($volume, 2, '.', ''),
                'hc_ai_escalation_offline_email' => self::settings_post_checkbox('hc_ai_escalation_offline_email'),
                'hc_ai_escalation_recipients' => implode(', ', $recipients),
            );
            $hck = array(
                'hck_email_notifications' => self::settings_post_checkbox('hck_email_notifications'),
                'hck_support_email' => $support_email,
            );
            $success_message = 'Notification preferences saved. HelpCenter alerts and HCK email settings remain independent.';
        } elseif ($section === 'security') {
            $media_enabled = self::settings_post_checkbox('hc_ai_support_media_enabled');
            $max_files = absint(self::settings_post_value('hc_ai_support_max_files_per_message', 3));
            $retention_days = absint(self::settings_post_value('hc_ai_support_attachment_retention_days', 30));
            $cleanup_enabled = self::settings_post_checkbox('hc_ai_support_attachment_auto_cleanup');
            $cleanup_frequency = sanitize_key(self::settings_post_value('hc_ai_support_attachment_cleanup_frequency', 'daily'));
            $hck_max_size = absint(self::settings_post_value('hck_max_attachment_size', 10));
            $hck_types_raw = (string) self::settings_post_value('hck_allowed_file_types', 'jpg,jpeg,png,webp,pdf,zip,doc,docx');
            $image_mb = absint(self::settings_post_value('hc_ai_support_image_max_mb', 5));
            $video_mb = absint(self::settings_post_value('hc_ai_support_video_max_mb', 20));
            $text_mb = absint(self::settings_post_value('hc_ai_support_text_max_mb', 2));
            $file_mb = absint(self::settings_post_value('hc_ai_support_file_max_mb', 10));
            $zip_mb = absint(self::settings_post_value('hc_ai_support_zip_max_mb', 20));
            $types = array_values(array_unique(array_filter(array_map(function ($type) {
                return preg_replace('/[^a-z0-9]/', '', strtolower(trim($type)));
            }, explode(',', $hck_types_raw)))));
            $blocked = function_exists('hck_blocked_extensions') ? array_map('strtolower', (array) hck_blocked_extensions()) : array('php', 'phtml', 'phar', 'cgi', 'pl', 'exe', 'sh', 'js', 'html', 'htm');
            $types = array_values(array_diff($types, $blocked));
            if ($max_files < 1 || $max_files > 3
                || $retention_days < 1 || $retention_days > 3650
                || !in_array($cleanup_frequency, array('daily', 'hc_weekly', 'hc_monthly'), true)
                || $hck_max_size < 1 || $hck_max_size > 100
                || !$types
                || min($image_mb, $video_mb, $text_mb, $file_mb, $zip_mb) < 1
                || max($image_mb, $video_mb, $text_mb, $file_mb, $zip_mb) > 100) {
                self::set_flash('settings-security', 'error', 'Check the file-count, file-size, retention, cleanup-frequency and allowed file-type values. Executable and blocked types are never accepted.');
                self::redirect('settings/security');
            }
            $helpcenter = array(
                'hc_ai_support_media_enabled' => $media_enabled,
                'hc_ai_support_max_files_per_message' => (string) $max_files,
                'hc_ai_support_image_max_mb' => (string) $image_mb,
                'hc_ai_support_video_max_mb' => (string) $video_mb,
                'hc_ai_support_text_max_mb' => (string) $text_mb,
                'hc_ai_support_file_max_mb' => (string) $file_mb,
                'hc_ai_support_zip_max_mb' => (string) $zip_mb,
                'hc_ai_support_attachment_retention_days' => (string) $retention_days,
                'hc_ai_support_attachment_auto_cleanup' => $cleanup_enabled,
                'hc_ai_support_attachment_cleanup_frequency' => $cleanup_frequency,
            );
            $hck = array(
                'hck_max_attachment_size' => (string) $hck_max_size,
                'hck_allowed_file_types' => implode(',', $types),
            );
            $success_message = 'Upload permissions, file limits and private attachment retention settings saved.';
        } elseif ($section === 'advanced') {
            $auto_close_enabled = self::settings_post_checkbox('hck_auto_close_enabled');
            $auto_close_days = absint(self::settings_post_value('hck_auto_close_days', 7));
            $reminder_days = absint(self::settings_post_value('hck_reminder_days', 3));
            $reopen_days = absint(self::settings_post_value('hck_reopen_window_days', 14));
            if ($auto_close_days < 1 || $auto_close_days > 90
                || $reminder_days < 1 || $reminder_days > 30
                || $reopen_days < 1 || $reopen_days > 90
                || ($auto_close_enabled === '1' && $reminder_days >= $auto_close_days)) {
                self::set_flash('settings-advanced', 'error', 'Use an auto-close period of 1–90 days, a reminder of 1–30 days before auto-close, and a reopen window of 1–90 days. No settings were changed.');
                self::redirect('settings/advanced');
            }
            $hck = array(
                'hck_auto_close_enabled' => $auto_close_enabled,
                'hck_auto_close_days' => (string) $auto_close_days,
                'hck_reminder_days' => (string) $reminder_days,
            );
            $options['hck_reopen_window_days'] = $reopen_days;
            $success_message = 'Advanced HCK lifecycle settings saved.';
        }

        $saved = self::control_panel_write_setting_values($helpcenter, $hck, $options);
        if (is_wp_error($saved)) {
            self::set_flash('settings-' . $section, 'error', $saved->get_error_message());
            self::redirect('settings/' . $section);
        }
        if ($section === 'security') {
            wp_clear_scheduled_hook('hc_ai_attachment_cleanup_daily');
            if ($cleanup_enabled === '1') {
                wp_schedule_event(time() + HOUR_IN_SECONDS, $cleanup_frequency, 'hc_ai_attachment_cleanup_daily');
            }
        }
        self::set_flash('settings-' . $section, 'success', $success_message);
        self::redirect('settings/' . $section);
    }

    private static function render_settings_form_open($section) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="hcp-settings-form">';
        echo '<input type="hidden" name="action" value="hc_cp_settings_save">';
        echo '<input type="hidden" name="settings_section" value="' . esc_attr($section) . '">';
        wp_nonce_field('hc_cp_settings_save_' . $section);
    }

    private static function render_settings_save_button($label = 'Save Settings') {
        echo '<div class="hcp-settings-save-row"><span>Changes are saved to the existing HelpCenter and HCK settings stores.</span><button type="submit" class="hcp-primary-button"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> ' . esc_html($label) . '</button></div>';
    }

    private static function render_settings_general() {
        $hc_history = HC_Core::get_setting('hc_ai_support_show_ai_history', '1');
        $hc_poll = max(1, min(3, absint(HC_Core::get_setting('hc_ai_support_poll_seconds', '2')) ?: 2));
        $hck_title = hck_get_setting('hck_site_title', 'Support Center');
        $hck_color = hck_get_setting('hck_primary_color', '#6366F1');
        ?>
        <?php self::render_settings_form_open('general'); ?>
        <section class="hcp-settings-grid">
            <article class="hcp-settings-card"><div class="hcp-settings-card-head"><span class="hcp-settings-icon"><i class="fa-solid fa-building" aria-hidden="true"></i></span><div><h3>HCK Support Center identity</h3><p>Public ticket-center title and accent colour.</p></div></div>
                <label><span>Support Center title</span><input type="text" name="hck_site_title" maxlength="120" value="<?php echo esc_attr($hck_title); ?>" required></label>
                <label><span>Primary colour</span><input type="color" name="hck_primary_color" value="<?php echo esc_attr($hck_color); ?>" required></label>
                <div class="hcp-settings-card-foot"><span>Changes affect HCK customer-facing branding only.</span><button type="submit" class="hcp-small-button">Save branding</button></div>
            </article>
            <article class="hcp-settings-card"><div class="hcp-settings-card-head"><span class="hcp-settings-icon"><i class="fa-solid fa-comments" aria-hidden="true"></i></span><div><h3>HelpCenter agent context</h3><p>Controls how much AI conversation context appears in assigned support tickets.</p></div></div>
                <label class="hcp-settings-switch"><input type="checkbox" name="hc_ai_support_show_ai_history" value="1" <?php checked($hc_history, '1'); ?>><span><strong>Show AI conversation history</strong><small>Allow assigned agents to review the complete AI conversation when handling a human handoff.</small></span></label>
                <label><span>Realtime fallback polling</span><select name="hc_ai_support_poll_seconds"><?php for ($n=1; $n<=3; $n++): ?><option value="<?php echo $n; ?>" <?php selected($hc_poll, $n); ?>>Every <?php echo $n; ?> second<?php echo $n===1?'':'s'; ?></option><?php endfor; ?></select><small>Used only when Ably realtime delivery is disconnected.</small></label>
                <div class="hcp-settings-card-foot"><span>Does not change Ably configuration or ticket ownership.</span><button type="submit" class="hcp-small-button">Save HelpCenter settings</button></div>
            </article>
        </section>
        <?php self::render_settings_save_button('Save general settings'); ?>
        <?php echo '</form>'; ?>
        <?php
    }

    private static function render_settings_assignment() {
        $strategy = HC_Core::get_setting('hc_ai_support_assignment_strategy', 'lowest_count');
        if (!in_array($strategy, array('lowest_count', 'capacity_balanced', 'capacity_performance'), true)) $strategy = 'lowest_count';
        $queue_aging = HC_Core::get_setting('hc_ai_support_queue_aging_enabled', '0');
        $queue_interval = max(1, min(1440, absint(HC_Core::get_setting('hc_ai_support_queue_aging_interval_minutes', '30')) ?: 30));
        $cooldown = max(0, min(240, absint(HC_Core::get_setting('hc_ai_support_assignment_interval_minutes', '7'))));
        $handoff_timeout = max(1, min(60, absint(HC_Core::get_setting('hc_ai_support_handoff_timeout_minutes', '5')) ?: 5));
        $handoff_policy = HC_Core::get_setting('hc_ai_support_handoff_policy', 'timeout');
        $default_capacity = max(1, min(500, absint(HC_Core::get_setting('hc_ai_support_default_workload_capacity', '1')) ?: 1));
        $hck_default_capacity = max(1, min(500, absint(function_exists('hck_get_setting') ? hck_get_setting('hck_default_agent_capacity', '15') : '15') ?: 15));
        $hc_auto = HC_Core::get_setting('hc_ai_support_auto_assign_enabled', '0');
        $hck_auto = hck_get_setting('hck_auto_assign_enabled', '0');
        ?>
        <?php self::render_settings_form_open('assignment'); ?>
        <section class="hcp-settings-card">
            <div class="hcp-settings-card-head"><span class="hcp-settings-icon"><i class="fa-solid fa-route" aria-hidden="true"></i></span><div><h3>Automatic assignment</h3><p>Turn the HelpCenter and HCK queues on or off independently. Disabled queues keep work for manual routing.</p></div></div>
            <div class="hcp-settings-two-col">
                <label class="hcp-settings-switch"><input type="checkbox" name="helpcenter_auto_assign" value="1" <?php checked($hc_auto, '1'); ?>><span><strong>Automatic HelpCenter assignment</strong><small>Human conversations and AI escalations only.</small></span></label>
                <label class="hcp-settings-switch"><input type="checkbox" name="hck_auto_assign" value="1" <?php checked($hck_auto, '1'); ?>><span><strong>Automatic HCK Ticket assignment</strong><small>Customer support tickets only. This switch does not affect HelpCenter routing.</small></span></label>
            </div>
        </section>
        <section class="hcp-settings-card">
            <div class="hcp-settings-card-head"><span class="hcp-settings-icon"><i class="fa-solid fa-scale-balanced" aria-hidden="true"></i></span><div><h3>Distribution and priority</h3><p>Choose how eligible agents with available capacity are balanced. Queue aging is applied independently to each product queue.</p></div></div>
            <div class="hcp-settings-two-col">
                <label><span>Agent distribution strategy</span><select name="strategy"><option value="lowest_count" <?php selected($strategy, 'lowest_count'); ?>>Lowest active count</option><option value="capacity_balanced" <?php selected($strategy, 'capacity_balanced'); ?>>Balanced by capacity utilisation</option><option value="capacity_performance" <?php selected($strategy, 'capacity_performance'); ?>>Capacity weighted with performance tie-break</option></select></label>
                <label class="hcp-settings-switch"><input type="checkbox" name="queue_aging_enabled" value="1" <?php checked($queue_aging, '1'); ?>><span><strong>Enable queue aging</strong><small>Age eligible items inside their own product queue. Does not combine HelpCenter and HCK queues.</small></span></label>
                <label><span>Queue aging interval (minutes)</span><input type="number" name="queue_aging_interval_minutes" min="1" max="1440" value="<?php echo $queue_interval; ?>" required></label>
                <label><span>Shared post-conversation cooldown (minutes)</span><input type="number" name="cooldown_minutes" min="0" max="240" value="<?php echo $cooldown; ?>" required><small>Availability protection is shared; active-work limits remain product-specific.</small></label>
            </div>
        </section>
        <section class="hcp-settings-card">
            <div class="hcp-settings-card-head"><span class="hcp-settings-icon"><i class="fa-solid fa-clock" aria-hidden="true"></i></span><div><h3>Handoff and capacity defaults</h3><p>Set when a HelpCenter handoff becomes a follow-up and the independent global default capacity for each product.</p></div></div>
            <div class="hcp-settings-two-col">
                <label><span>Handoff policy</span><select name="handoff_policy"><option value="timeout" <?php selected($handoff_policy, 'timeout'); ?>>Create follow-up after timeout</option><option value="wait_assignment" <?php selected($handoff_policy, 'wait_assignment'); ?>>Wait until an agent is assigned</option></select></label>
                <label><span>Handoff timeout (minutes)</span><input type="number" name="handoff_timeout_minutes" min="1" max="60" value="<?php echo $handoff_timeout; ?>" required><small>Only used by the timeout policy.</small></label>
                <label><span>Default HelpCenter conversation capacity</span><input type="number" name="default_workload_capacity" min="1" max="500" value="<?php echo $default_capacity; ?>" required><small>Global default used when no agent or team override exists.</small></label>
                <label><span>Default HCK Ticket capacity</span><input type="number" name="hck_default_ticket_capacity" min="1" max="500" value="<?php echo $hck_default_capacity; ?>" required><small>HCK's global default is stored separately from HelpCenter.</small></label>
            </div>
        </section>
        <?php self::render_settings_save_button('Save assignment policy'); ?>
        <?php echo '</form>'; ?>
        <?php
    }

    private static function render_settings_team() {
        $rows = self::team_manager_rows();
        $agent_count = 0;
        $fallbacks = 0;
        foreach ($rows as $row) {
            $agent_count += count((array) ($row['agents'] ?? array()));
            if (($row['manager']['role'] ?? '') === 'administrator') $fallbacks++;
        }
        ?>
        <div class="hcp-settings-grid">
            <article class="hcp-settings-card">
                <div class="hcp-settings-card-head"><span class="hcp-settings-icon"><i class="fa-solid fa-people-group" aria-hidden="true"></i></span><div><h3>Team ownership policy</h3><p>Every Support Agent has one assigned manager. Managers are existing Support Manager WordPress accounts; no additional team or department identity is created.</p></div></div>
                <div class="hcp-settings-stat-row"><div><strong><?php echo count($rows); ?></strong><span>Teams visible</span></div><div><strong><?php echo $agent_count; ?></strong><span>Assigned agents</span></div><div><strong><?php echo $fallbacks; ?></strong><span>Admin fallback teams</span></div></div>
                <p class="hcp-settings-note">Manager role changes and manager demotion are protected by the replacement-manager transfer workflow. Administrators retain global visibility; managers are restricted to their own direct reports.</p>
                <div class="hcp-settings-card-foot"><a class="hcp-small-button" href="<?php echo esc_url(home_url('/control-panel/teams-and-management/managers/')); ?>">Manage teams</a><a class="hcp-text-link" href="<?php echo esc_url(home_url('/control-panel/users-and-roles/')); ?>">Users &amp; Roles</a></div>
            </article>
            <article class="hcp-settings-card">
                <div class="hcp-settings-card-head"><span class="hcp-settings-icon"><i class="fa-solid fa-list-check" aria-hidden="true"></i></span><div><h3>Independent queue participation</h3><p>HelpCenter and HCK queue inclusion is managed separately for each agent.</p></div></div>
                <p class="hcp-settings-note">Excluding an agent from a product queue prevents new automatic assignments in that queue. It does not change login availability, remove existing assignments or affect the other product.</p>
                <div class="hcp-settings-card-foot"><a class="hcp-small-button" href="<?php echo esc_url(home_url('/control-panel/agent-directory/')); ?>">Open Agent Directory</a><a class="hcp-text-link" href="<?php echo esc_url(home_url('/control-panel/teams-and-management/workload/')); ?>">Team workload</a></div>
            </article>
        </div>
        <?php
    }

    private static function render_settings_availability() {
        $directory = class_exists('HC_Agent_Portal') ? HC_Agent_Portal::get_agent_directory_data(null) : array('agents' => array());
        $agents = (array) ($directory['agents'] ?? array());
        $online = count(array_filter($agents, function ($agent) { return !empty($agent['online']); }));
        $offline = max(0, count($agents) - $online);
        ?>
        <div class="hcp-settings-grid">
            <article class="hcp-settings-card">
                <div class="hcp-settings-card-head"><span class="hcp-settings-icon"><i class="fa-solid fa-signal" aria-hidden="true"></i></span><div><h3>Live agent availability</h3><p>Current staff presence from the existing HelpCenter heartbeat and availability ledger.</p></div></div>
                <div class="hcp-settings-stat-row"><div><strong><?php echo $online; ?></strong><span>Online</span></div><div><strong><?php echo $offline; ?></strong><span>Offline</span></div><div><strong><?php echo count($agents); ?></strong><span>Staff records</span></div></div>
                <p class="hcp-settings-note">An agent is shown online only while the availability flag is enabled and its heartbeat is fresh (35 seconds). Force logout writes a durable offline marker and invalidates the agent's WordPress sessions.</p>
                <div class="hcp-settings-card-foot"><a class="hcp-small-button" href="<?php echo esc_url(home_url('/control-panel/agent-directory/')); ?>">Manage agent availability</a></div>
            </article>
            <article class="hcp-settings-card">
                <div class="hcp-settings-card-head"><span class="hcp-settings-icon"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i></span><div><h3>Shared presence, separate workload</h3><p>Availability is shared across the support platform; capacity and queue participation are product-specific.</p></div></div>
                <p class="hcp-settings-note">The system does not allow a queue exclusion to silently mark an agent offline. Cooldown is configured on Assignment Settings. Heartbeat freshness is a safety threshold, not an administrator-tunable timeout.</p>
                <div class="hcp-settings-card-foot"><a class="hcp-small-button" href="<?php echo esc_url(home_url('/control-panel/settings/assignment/')); ?>">Assignment settings</a><a class="hcp-text-link" href="<?php echo esc_url(home_url('/control-panel/agent-directory/')); ?>">Agent directory</a></div>
            </article>
        </div>
        <?php
    }

    private static function render_settings_notifications() {
        $enabled = HC_Core::get_setting('hc_ai_support_notifications_enabled', '1');
        $browser = HC_Core::get_setting('hc_ai_support_browser_notifications', '1');
        $sound = HC_Core::get_setting('hc_ai_support_alert_sound', 'urgent');
        $volume = max(0.2, min(1, (float) HC_Core::get_setting('hc_ai_support_alert_volume', '0.9')));
        $offline_email = HC_Core::get_setting('hc_ai_escalation_offline_email', '1');
        $recipients = HC_Core::get_setting('hc_ai_escalation_recipients', get_option('admin_email'));
        $hck_email = hck_get_setting('hck_email_notifications', '1');
        $hck_support_email = hck_get_setting('hck_support_email', get_option('admin_email'));
        ?>
        <?php self::render_settings_form_open('notifications'); ?>
        <section class="hcp-settings-card">
            <div class="hcp-settings-card-head"><span class="hcp-settings-icon"><i class="fa-solid fa-bell" aria-hidden="true"></i></span><div><h3>Shared agent alerts</h3><p>The sound policy is shared by HelpCenter and HCK agent workspaces. Each agent can still mute alerts and adjust their own volume.</p></div></div>
            <div class="hcp-settings-two-col">
                <label class="hcp-settings-switch"><input type="checkbox" name="hc_ai_support_notifications_enabled" value="1" <?php checked($enabled, '1'); ?>><span><strong>Enable message sound alerts</strong><small>Administrator-selected sound for new messages and assigned work.</small></span></label>
                <label class="hcp-settings-switch"><input type="checkbox" name="hc_ai_support_browser_notifications" value="1" <?php checked($browser, '1'); ?>><span><strong>Enable browser notifications</strong><small>Browsers still require permission from the device user.</small></span></label>
                <label><span>Global sound</span><select name="hc_ai_support_alert_sound"><?php foreach (array('urgent'=>'Urgent · multi-tone','bell'=>'Bright bell','classic'=>'Classic ring','digital'=>'Digital ping','chime'=>'Chime','soft'=>'Soft tone') as $key=>$label): ?><option value="<?php echo esc_attr($key); ?>" <?php selected($sound, $key); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label>
                <label><span>Global sound volume</span><input type="range" name="hc_ai_support_alert_volume" min="0.2" max="1" step="0.05" value="<?php echo esc_attr(number_format($volume, 2, '.', '')); ?>"><small>Individual agent volume preferences remain independent.</small></label>
            </div>
        </section>
        <section class="hcp-settings-card">
            <div class="hcp-settings-card-head"><span class="hcp-settings-icon"><i class="fa-solid fa-envelope" aria-hidden="true"></i></span><div><h3>HelpCenter follow-up alerts</h3><p>These emails are used when a handoff needs follow-up notification.</p></div></div>
            <label class="hcp-settings-switch"><input type="checkbox" name="hc_ai_escalation_offline_email" value="1" <?php checked($offline_email, '1'); ?>><span><strong>Notify when no agent joins within the handoff window</strong><small>HelpCenter-specific notification; HCK email preferences are separate.</small></span></label>
            <label><span>Follow-up notification recipients</span><input type="text" name="hc_ai_escalation_recipients" value="<?php echo esc_attr($recipients); ?>" placeholder="support@example.com, manager@example.com"><small>Enter one or more valid email addresses, separated by commas.</small></label>
        </section>
        <section class="hcp-settings-card">
            <div class="hcp-settings-card-head"><span class="hcp-settings-icon"><i class="fa-solid fa-ticket" aria-hidden="true"></i></span><div><h3>HCK email notifications</h3><p>Controls HCK ticket email delivery independently from browser and sound alerts.</p></div></div>
            <div class="hcp-settings-two-col">
                <label class="hcp-settings-switch"><input type="checkbox" name="hck_email_notifications" value="1" <?php checked($hck_email, '1'); ?>><span><strong>Enable HCK email notifications</strong><small>Does not change HelpCenter chat alerts or agent browser preferences.</small></span></label>
                <label><span>HCK support email</span><input type="email" name="hck_support_email" value="<?php echo esc_attr($hck_support_email); ?>" required></label>
            </div>
        </section>
        <?php self::render_settings_save_button('Save notification settings'); ?>
        <?php echo '</form>'; ?>
        <?php
    }

    private static function render_settings_security() {
        $media = HC_Core::get_setting('hc_ai_support_media_enabled', '1');
        $max_files = max(1, min(3, absint(HC_Core::get_setting('hc_ai_support_max_files_per_message', '3')) ?: 3));
        $retention = max(1, min(3650, absint(HC_Core::get_setting('hc_ai_support_attachment_retention_days', '30')) ?: 30));
        $cleanup = HC_Core::get_setting('hc_ai_support_attachment_auto_cleanup', '1');
        $frequency = HC_Core::get_setting('hc_ai_support_attachment_cleanup_frequency', 'daily');
        $image_mb = max(1, min(100, absint(HC_Core::get_setting('hc_ai_support_image_max_mb', '5')) ?: 5));
        $video_mb = max(1, min(100, absint(HC_Core::get_setting('hc_ai_support_video_max_mb', '20')) ?: 20));
        $text_mb = max(1, min(100, absint(HC_Core::get_setting('hc_ai_support_text_max_mb', '2')) ?: 2));
        $file_mb = max(1, min(100, absint(HC_Core::get_setting('hc_ai_support_file_max_mb', '10')) ?: 10));
        $zip_mb = max(1, min(100, absint(HC_Core::get_setting('hc_ai_support_zip_max_mb', '20')) ?: 20));
        $hck_size = max(1, min(100, absint(hck_get_setting('hck_max_attachment_size', '10')) ?: 10));
        $hck_types = hck_get_setting('hck_allowed_file_types', 'jpg,jpeg,png,webp,pdf,zip,doc,docx');
        ?>
        <?php self::render_settings_form_open('security'); ?>
        <section class="hcp-settings-card">
            <div class="hcp-settings-card-head"><span class="hcp-settings-icon"><i class="fa-solid fa-paperclip" aria-hidden="true"></i></span><div><h3>HelpCenter conversation attachments</h3><p>File sharing and per-file-class limits for HelpCenter customer/agent conversations.</p></div></div>
            <label class="hcp-settings-switch"><input type="checkbox" name="hc_ai_support_media_enabled" value="1" <?php checked($media, '1'); ?>><span><strong>Allow conversation file sharing</strong><small>Master switch for HelpCenter conversation attachments.</small></span></label>
            <div class="hcp-settings-two-col">
                <label><span>Maximum files per message</span><input type="number" name="hc_ai_support_max_files_per_message" min="1" max="3" value="<?php echo $max_files; ?>" required></label>
                <label><span>Private attachment retention (days)</span><input type="number" name="hc_ai_support_attachment_retention_days" min="1" max="3650" value="<?php echo $retention; ?>" required><small>Expired, eligible private attachments are removed by the scheduled cleanup.</small></label>
            </div>
            <div class="hcp-settings-two-col">
                <label><span>Images · MB</span><input type="number" name="hc_ai_support_image_max_mb" min="1" max="100" value="<?php echo $image_mb; ?>" required></label>
                <label><span>Videos · MB</span><input type="number" name="hc_ai_support_video_max_mb" min="1" max="100" value="<?php echo $video_mb; ?>" required></label>
                <label><span>Text / CSV · MB</span><input type="number" name="hc_ai_support_text_max_mb" min="1" max="100" value="<?php echo $text_mb; ?>" required></label>
                <label><span>PDF / documents · MB</span><input type="number" name="hc_ai_support_file_max_mb" min="1" max="100" value="<?php echo $file_mb; ?>" required></label>
                <label><span>ZIP · MB</span><input type="number" name="hc_ai_support_zip_max_mb" min="1" max="100" value="<?php echo $zip_mb; ?>" required></label>
            </div>
            <div class="hcp-settings-two-col">
                <label class="hcp-settings-switch"><input type="checkbox" name="hc_ai_support_attachment_auto_cleanup" value="1" <?php checked($cleanup, '1'); ?>><span><strong>Enable scheduled private-file cleanup</strong><small>Only eligible expired, unreferenced private attachment objects are cleaned.</small></span></label>
                <label><span>Cleanup frequency</span><select name="hc_ai_support_attachment_cleanup_frequency"><option value="daily" <?php selected($frequency, 'daily'); ?>>Daily</option><option value="hc_weekly" <?php selected($frequency, 'hc_weekly'); ?>>Weekly</option><option value="hc_monthly" <?php selected($frequency, 'hc_monthly'); ?>>Every 30 days</option></select></label>
            </div>
        </section>
        <section class="hcp-settings-card">
            <div class="hcp-settings-card-head"><span class="hcp-settings-icon"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i></span><div><h3>HCK Ticket attachments</h3><p>HCK has a separate maximum file size and extension allow-list. Executable and blocked extensions remain denied server-side.</p></div></div>
            <div class="hcp-settings-two-col">
                <label><span>Maximum file size · MB</span><input type="number" name="hck_max_attachment_size" min="1" max="100" value="<?php echo $hck_size; ?>" required></label>
                <label><span>Allowed file extensions</span><input type="text" name="hck_allowed_file_types" value="<?php echo esc_attr($hck_types); ?>" placeholder="jpg,jpeg,png,webp,pdf,zip,doc,docx" required><small>Comma-separated. Executable and blocked extensions are removed automatically.</small></label>
            </div>
        </section>
        <?php self::render_settings_save_button('Save security settings'); ?>
        <?php echo '</form>'; ?>
        <?php
    }

    private static function render_settings_advanced() {
        $auto_close = hck_get_setting('hck_auto_close_enabled', '1');
        $auto_close_days = max(1, min(90, absint(hck_get_setting('hck_auto_close_days', '7')) ?: 7));
        $reminder_days = max(1, min(30, absint(hck_get_setting('hck_reminder_days', '3')) ?: 3));
        $reopen_days = max(1, min(90, absint(get_option('hck_reopen_window_days', 14)) ?: 14));
        ?>
        <?php self::render_settings_form_open('advanced'); ?>
        <section class="hcp-settings-card">
            <div class="hcp-settings-card-head"><span class="hcp-settings-icon"><i class="fa-solid fa-gears" aria-hidden="true"></i></span><div><h3>HCK ticket lifecycle</h3><p>Control reminder timing and automatic closure of inactive HCK tickets. These rules do not close HelpCenter conversations.</p></div></div>
            <label class="hcp-settings-switch"><input type="checkbox" name="hck_auto_close_enabled" value="1" <?php checked($auto_close, '1'); ?>><span><strong>Enable automatic ticket closure</strong><small>When enabled, inactive HCK tickets close after the configured period.</small></span></label>
            <div class="hcp-settings-two-col">
                <label><span>Auto-close after (days)</span><input type="number" name="hck_auto_close_days" min="1" max="90" value="<?php echo $auto_close_days; ?>" required></label>
                <label><span>Send reminder after (days)</span><input type="number" name="hck_reminder_days" min="1" max="30" value="<?php echo $reminder_days; ?>" required><small>Must be earlier than auto-close when automatic closure is enabled.</small></label>
                <label><span>Customer reopen request window (days)</span><input type="number" name="hck_reopen_window_days" min="1" max="90" value="<?php echo $reopen_days; ?>" required><small>Reopen requests still require agent or supervisor approval.</small></label>
            </div>
        </section>
        <section class="hcp-settings-card">
            <div class="hcp-settings-card-head"><span class="hcp-settings-icon"><i class="fa-solid fa-circle-info" aria-hidden="true"></i></span><div><h3>Advanced runtime controls</h3><p>Ably credentials, Cloudflare/R2 and AI provider settings remain in Platform Configuration. This page changes only the HCK lifecycle values above.</p></div></div>
            <div class="hcp-settings-card-foot"><a class="hcp-small-button" href="<?php echo esc_url(home_url('/support-operations/platform/')); ?>">Open Platform Configuration</a><a class="hcp-text-link" href="<?php echo esc_url(home_url('/control-panel/settings/assignment/')); ?>">Assignment &amp; queue policy</a></div>
        </section>
        <?php self::render_settings_save_button('Save advanced settings'); ?>
        <?php echo '</form>'; ?>
        <?php
    }

    public static function render_settings($section) {
        if (!current_user_can('manage_options')) {
            echo '<div class="hcp-notice hcp-notice-error" role="alert">Administrator access is required to view Control Panel Settings.</div>';
            return;
        }
        $section = sanitize_key($section);
        $allowed = array('general', 'assignment', 'team', 'availability', 'notifications', 'security', 'advanced');
        if (!in_array($section, $allowed, true)) {
            echo '<div class="hcp-notice hcp-notice-error" role="alert">Unknown settings section.</div>';
            return;
        }
        echo self::user_flash('settings-' . $section);
        if ($section === 'general') self::render_settings_general();
        elseif ($section === 'assignment') self::render_settings_assignment();
        elseif ($section === 'team') self::render_settings_team();
        elseif ($section === 'availability') self::render_settings_availability();
        elseif ($section === 'notifications') self::render_settings_notifications();
        elseif ($section === 'security') self::render_settings_security();
        elseif ($section === 'advanced') self::render_settings_advanced();
    }


    private static function require_manager_or_admin($nonce_action) {
        $user = wp_get_current_user();
        $is_manager = $user && in_array('hc_support_manager', (array) $user->roles, true);
        if (!is_user_logged_in() || (!current_user_can('manage_options') && !$is_manager)) {
            wp_die('<h1>Control Panel access required</h1><p>An administrator or Support Manager account is required.</p>', 'Control Panel access required', array('response' => 403));
        }
        check_admin_referer($nonce_action);
    }

    private static function table_is_available($table) {
        global $wpdb;
        $wpdb->last_error = '';
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
        return empty($wpdb->last_error) && $found === $table;
    }

    private static function current_manager_team_ids() {
        if (current_user_can('manage_options')) return array();
        if (!class_exists('HC_Agent_Team_Management')) return array();
        $team = HC_Agent_Team_Management::agents_for_manager(get_current_user_id());
        return array_values(array_unique(array_filter(array_map('absint', wp_list_pluck((array) $team, 'ID')))));
    }

    private static function announcement_recipient_ids($raw) {
        $ids = is_array($raw) ? $raw : preg_split('/[,;\s]+/', (string) $raw);
        $ids = array_values(array_unique(array_filter(array_map('absint', $ids))));
        if (!$ids) return array();
        $users = get_users(array(
            'include' => $ids,
            'role__in' => array('hc_support_agent', 'hc_support_manager'),
            'fields' => 'ID',
            'number' => 1000,
        ));
        return array_values(array_intersect($ids, array_map('absint', (array) $users)));
    }

    public static function handle_announcement_action() {
        self::require_manager_or_admin('hc_cp_announcement_action');
        global $wpdb;
        $announcements = $wpdb->prefix . 'hc_agent_announcements';
        $task_raw = isset($_POST['task']) && is_scalar($_POST['task']) ? wp_unslash($_POST['task']) : 'create';
        $task = sanitize_key($task_raw);
        if (!self::table_is_available($announcements)) {
            self::set_flash('announcements', 'error', 'Announcement storage is unavailable. No changes were made.');
            self::redirect('announcements');
        }

        if ($task === 'archive') {
            $id_raw = isset($_POST['announcement_id']) && is_scalar($_POST['announcement_id']) ? wp_unslash($_POST['announcement_id']) : 0;
            $id = absint($id_raw);
            $row = $id ? $wpdb->get_row($wpdb->prepare("SELECT id,created_by,status FROM {$announcements} WHERE id=%d", $id)) : null;
            if (!$row || (!current_user_can('manage_options') && (int) $row->created_by !== get_current_user_id())) {
                self::set_flash('announcements', 'error', 'This announcement is not available for you to archive.');
                self::redirect('announcements');
            }
            $saved = $wpdb->update($announcements, array('status' => 'archived', 'updated_at' => current_time('mysql')), array('id' => $id), array('%s','%s'), array('%d'));
            self::set_flash('announcements', $saved === false ? 'error' : 'success', $saved === false ? 'The announcement could not be archived.' : 'Announcement archived.');
            self::redirect('announcements');
        }

        if ($task !== 'create') {
            self::set_flash('announcements', 'error', 'Unsupported announcement action.');
            self::redirect('announcements');
        }

        $title_raw = isset($_POST['title']) && is_scalar($_POST['title']) ? wp_unslash($_POST['title']) : '';
        $message_raw = isset($_POST['message']) && is_scalar($_POST['message']) ? wp_unslash($_POST['message']) : '';
        $severity_raw = isset($_POST['severity']) && is_scalar($_POST['severity']) ? wp_unslash($_POST['severity']) : 'info';
        $link_raw = isset($_POST['link_url']) && is_scalar($_POST['link_url']) ? wp_unslash($_POST['link_url']) : '';
        $title = sanitize_text_field($title_raw);
        $message = sanitize_textarea_field($message_raw);
        $severity = sanitize_key($severity_raw);
        $link = esc_url_raw($link_raw);
        $title_length = function_exists('mb_strlen') ? mb_strlen($title) : strlen($title);
        $message_length = function_exists('mb_strlen') ? mb_strlen($message) : strlen($message);
        if ($title === '' || $title_length > 190 || $message === '' || $message_length > 5000
            || !in_array($severity, array('info','important','urgent'), true)) {
            self::set_flash('announcements', 'error', 'Enter a title, a message of up to 5,000 characters and a valid priority.');
            self::redirect('announcements');
        }

        $recipients = array();
        $audience = 'all';
        if (current_user_can('manage_options')) {
            $audience_raw = isset($_POST['audience']) && is_scalar($_POST['audience']) ? wp_unslash($_POST['audience']) : 'all';
            $audience = sanitize_key($audience_raw);
            if (!in_array($audience, array('all','selected'), true)) $audience = 'all';
            if ($audience === 'selected') {
                $recipient_raw = isset($_POST['recipient_ids']) ? wp_unslash($_POST['recipient_ids']) : array();
                if (!is_array($recipient_raw)) $recipient_raw = array();
                $recipient_raw = array_values(array_filter($recipient_raw, 'is_scalar'));
                $recipients = self::announcement_recipient_ids($recipient_raw);
                if (!$recipients) {
                    self::set_flash('announcements', 'error', 'Choose at least one Support Agent or Support Manager.');
                    self::redirect('announcements');
                }
            }
        } else {
            $audience = 'selected';
            $recipients = self::current_manager_team_ids();
            $recipients[] = get_current_user_id();
            $recipients = array_values(array_unique(array_filter(array_map('absint', $recipients))));
            if (count($recipients) < 2) {
                self::set_flash('announcements', 'error', 'Your team does not have any direct reports to receive this announcement yet.');
                self::redirect('announcements');
            }
        }

        $expires = null;
        $expires_input = isset($_POST['expires_at']) && is_scalar($_POST['expires_at']) ? wp_unslash($_POST['expires_at']) : '';
        $expires_raw = sanitize_text_field($expires_input);
        if ($expires_raw !== '') {
            $timestamp = strtotime($expires_raw);
            if (!$timestamp || $timestamp <= current_time('timestamp')) {
                self::set_flash('announcements', 'error', 'The expiry date and time must be in the future.');
                self::redirect('announcements');
            }
            $expires = wp_date('Y-m-d H:i:s', $timestamp);
        }

        $now = current_time('mysql');
        $saved = $wpdb->insert($announcements, array(
            'title' => $title,
            'message' => $message,
            'severity' => $severity,
            'audience' => $audience,
            'recipient_ids' => $audience === 'selected' ? implode(',', $recipients) : '',
            'link_url' => $link,
            'published_at' => $now,
            'expires_at' => $expires,
            'status' => 'published',
            'created_by' => get_current_user_id(),
            'created_at' => $now,
            'updated_at' => $now,
        ), array('%s','%s','%s','%s','%s','%s','%s','%s','%s','%d','%s','%s'));
        if (!$saved) {
            self::set_flash('announcements', 'error', 'The announcement could not be saved. Please retry.');
            self::redirect('announcements');
        }

        $id = (int) $wpdb->insert_id;
        $verified = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$announcements} WHERE id=%d AND status='published'", $id));
        if (!$verified) {
            self::set_flash('announcements', 'error', 'The announcement save could not be verified. Check the list before retrying.');
            self::redirect('announcements');
        }
        if (class_exists('HC_Realtime') && method_exists('HC_Realtime', 'publish_staff_event')) {
            HC_Realtime::publish_staff_event('agent.announcement', array('announcement_id' => $id, 'audience' => $audience));
        }
        self::set_flash('announcements', 'success', 'Announcement published and saved to the existing staff announcement feed.');
        self::redirect('announcements');
    }

    public static function render_announcements() {
        if (!current_user_can('manage_options') && !(wp_get_current_user() && in_array('hc_support_manager', (array) wp_get_current_user()->roles, true))) {
            echo '<div class="hcp-notice hcp-notice-error" role="alert">A Support Manager or site administrator account is required.</div>';
            return;
        }
        global $wpdb;
        $announcements = $wpdb->prefix . 'hc_agent_announcements';
        $reads = $wpdb->prefix . 'hc_agent_announcement_reads';
        echo self::user_flash('announcements');
        if (!self::table_is_available($announcements) || !self::table_is_available($reads)) {
            echo '<div class="hcp-notice hcp-notice-error" role="alert">The existing staff announcement service is not ready. The Control Panel has not created a second announcement store.</div>';
            return;
        }

        $is_admin = current_user_can('manage_options');
        $team_ids = self::current_manager_team_ids();
        $announcement_sql = "SELECT a.*,(SELECT COUNT(*) FROM {$reads} r WHERE r.announcement_id=a.id) AS read_count FROM {$announcements} a";
        $announcement_args = array();
        if (!$is_admin) {
            $recipient_scope = array_values(array_unique(array_filter(array_merge($team_ids, array(get_current_user_id())))));
            $recipient_checks = array();
            foreach ($recipient_scope as $recipient_id) {
                $recipient_checks[] = "FIND_IN_SET(%d, REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(a.recipient_ids, ';', ','), ' ', ','), CHAR(9), ','), CHAR(10), ','), CHAR(13), ',')) > 0";
                $announcement_args[] = $recipient_id;
            }
            $scope_sql = $recipient_checks ? implode(' OR ', $recipient_checks) : '1=0';
            array_unshift($announcement_args, get_current_user_id());
            $announcement_sql .= " WHERE (a.audience='all' OR a.created_by=%d OR ({$scope_sql}))";
        }
        $announcement_sql .= " ORDER BY a.published_at DESC,a.id DESC LIMIT 80";
        $wpdb->last_error = '';
        $announcement_query = $announcement_args ? $wpdb->prepare($announcement_sql, $announcement_args) : $announcement_sql;
        $visible = $wpdb->get_results($announcement_query);
        if (!empty($wpdb->last_error) || !is_array($visible)) {
            echo '<div class="hcp-notice hcp-notice-error" role="alert">Announcements could not be loaded because the database query failed. No announcement history was changed.</div>';
            $visible = array();
        }
        $recipients = $is_admin ? get_users(array(
            'role__in' => array('hc_support_agent','hc_support_manager'),
            'orderby' => 'display_name',
            'order' => 'ASC',
            'number' => 1000,
        )) : array();
        ?>
        <div class="hcp-content-intro">
            <div><span class="hcp-kicker">TEAM COMMUNICATION</span><h2>Announcements</h2><p>Publish operational updates using the existing Agent Desk announcement feed. Read receipts remain shared with the Agent Desk.</p></div>
            <span class="hcp-status-pill"><i></i> <?php echo count(array_filter($visible, function($row) { return $row->status === 'published'; })); ?> published</span>
        </div>
        <section class="hcp-form-card hcp-cp-announcement-form">
            <div class="hcp-form-heading"><span class="hcp-form-icon"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i></span><div><h3>Publish an announcement</h3><p><?php echo $is_admin ? 'Send a notice to all support staff or selected recipients.' : 'This announcement will go only to your direct-report agents and your own manager account.'; ?></p></div></div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hcp-standard-form">
                <input type="hidden" name="action" value="hc_cp_announcement_action"><input type="hidden" name="task" value="create"><?php wp_nonce_field('hc_cp_announcement_action'); ?>
                <div class="hcp-form-grid">
                    <label><span>Announcement title</span><input type="text" name="title" maxlength="190" required placeholder="e.g. Updated handoff process"></label>
                    <label><span>Priority</span><select name="severity"><option value="info">Information</option><option value="important">Important</option><option value="urgent">Urgent</option></select></label>
                    <?php if ($is_admin): ?>
                        <label><span>Audience</span><select name="audience" id="hcp-announcement-audience"><option value="all">All support agents and managers</option><option value="selected">Selected staff</option></select></label>
                    <?php else: ?>
                        <label><span>Audience</span><input type="text" value="Your direct-report team" disabled><small>Managers cannot send a team announcement to other teams.</small></label>
                    <?php endif; ?>
                    <label><span>Optional link</span><input type="url" name="link_url" placeholder="https://…"></label>
                    <label><span>Auto-expire (optional)</span><input type="datetime-local" name="expires_at"></label>
                    <label class="hcp-form-wide"><span>Message</span><textarea name="message" rows="5" maxlength="5000" required placeholder="Write the announcement…"></textarea></label>
                </div>
                <?php if ($is_admin): ?>
                    <div id="hcp-announcement-recipients" class="hcp-recipient-grid" hidden>
                        <strong>Select recipients</strong>
                        <div><?php foreach ($recipients as $recipient): ?><label><input type="checkbox" name="recipient_ids[]" value="<?php echo (int) $recipient->ID; ?>"> <span><?php echo esc_html($recipient->display_name ?: $recipient->user_login); ?></span><small><?php echo in_array('hc_support_manager', (array) $recipient->roles, true) ? 'Manager' : 'Agent'; ?></small></label><?php endforeach; ?></div>
                    </div>
                    <script>
                    (function(){var audience=document.getElementById('hcp-announcement-audience'),box=document.getElementById('hcp-announcement-recipients');if(audience&&box)audience.addEventListener('change',function(){box.hidden=audience.value!=='selected'});})();
                    </script>
                <?php else: ?>
                    <p class="hcp-form-note">Recipients are taken from the existing manager-to-agent team assignments at publish time. Changing team membership later does not rewrite a published audience.</p>
                <?php endif; ?>
                <div class="hcp-form-foot"><span><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Uses the durable shared announcement and read-receipt tables. Nothing is sent through AJAX.</span><button type="submit" class="hcp-primary-button"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Publish announcement</button></div>
            </form>
        </section>
        <section class="hcp-surface hcp-cp-announcement-list">
            <div class="hcp-section-heading"><div><h3>Announcement history</h3><p>Recent notices and their read receipts.</p></div></div>
            <?php if (!$visible): ?><p class="hcp-empty-state">No announcements are available in this workspace yet.</p><?php else: ?>
                <div class="hcp-cp-announcement-grid">
                <?php foreach ($visible as $row):
                    $author = get_userdata((int) $row->created_by);
                    $can_archive = $row->status === 'published' && ($is_admin || (int) $row->created_by === get_current_user_id());
                    $audience_label = $row->audience === 'all' ? 'All support staff' : 'Selected staff';
                    $read_count = (int) $row->read_count;
                ?>
                    <article class="hcp-cp-announcement-card">
                        <header><span class="hcp-announcement-priority is-<?php echo esc_attr($row->severity); ?>"><?php echo esc_html(strtoupper($row->severity)); ?></span><span class="hcp-role-badge <?php echo $row->status === 'published' ? 'is-manager' : ''; ?>"><?php echo esc_html(ucfirst($row->status)); ?></span></header>
                        <h3><?php echo esc_html($row->title); ?></h3>
                        <p><?php echo nl2br(esc_html($row->message)); ?></p>
                        <div class="hcp-cp-card-meta"><span><?php echo esc_html($audience_label); ?></span><span><?php echo $read_count; ?> read</span><span><?php echo esc_html($row->published_at); ?></span></div>
                        <div class="hcp-cp-card-meta"><span>Published by <?php echo esc_html($author ? ($author->display_name ?: $author->user_login) : 'Former staff member'); ?></span><?php if (!empty($row->expires_at)): ?><span>Expires <?php echo esc_html($row->expires_at); ?></span><?php endif; ?></div>
                        <?php if (!empty($row->link_url)): ?><a class="hcp-text-link" href="<?php echo esc_url($row->link_url); ?>" target="_blank" rel="noopener noreferrer">Open announcement link <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a><?php endif; ?>
                        <?php if ($can_archive): ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hcp-cp-card-action"><input type="hidden" name="action" value="hc_cp_announcement_action"><input type="hidden" name="task" value="archive"><input type="hidden" name="announcement_id" value="<?php echo (int) $row->id; ?>"><?php wp_nonce_field('hc_cp_announcement_action'); ?><button type="submit" class="hcp-small-button is-danger">Archive announcement</button></form><?php endif; ?>
                    </article>
                <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <?php
    }

    public static function handle_bug_report_action() {
        self::require_manager_or_admin('hc_cp_bug_report_action');
        global $wpdb;
        $table = $wpdb->prefix . 'hc_agent_bug_reports';
        if (!self::table_is_available($table)) {
            self::set_flash('bug-reports', 'error', 'Bug report storage is unavailable. No changes were made.');
            self::redirect('bug-reports');
        }
        $id_raw = isset($_POST['report_id']) && is_scalar($_POST['report_id']) ? wp_unslash($_POST['report_id']) : 0;
        $id = absint($id_raw);
        $status_raw = isset($_POST['status']) && is_scalar($_POST['status']) ? wp_unslash($_POST['status']) : 'new';
        $status = sanitize_key($status_raw);
        if (!$id || !in_array($status, array('new','in_review','resolved'), true)) {
            self::set_flash('bug-reports', 'error', 'Choose a valid report and status.');
            self::redirect('bug-reports');
        }
        $row = $wpdb->get_row($wpdb->prepare("SELECT id,user_id FROM {$table} WHERE id=%d", $id));
        if (!$row) {
            self::set_flash('bug-reports', 'error', 'The selected bug report no longer exists.');
            self::redirect('bug-reports');
        }
        $note_raw = isset($_POST['admin_note']) && is_scalar($_POST['admin_note']) ? wp_unslash($_POST['admin_note']) : '';
        $note = sanitize_textarea_field($note_raw);
        $note_length = function_exists('mb_strlen') ? mb_strlen($note) : strlen($note);
        if ($note_length > 2000) {
            self::set_flash('bug-reports', 'error', 'The internal note must be 2,000 characters or fewer.');
            self::redirect('bug-reports');
        }

        $actor_id = get_current_user_id();
        $updated_at = current_time('mysql');
        $failure_message = 'The report could not be updated.';
        if (current_user_can('manage_options')) {
            // Administrators retain the existing unrestricted report-triage path.
            $saved = $wpdb->update($table, array(
                'status' => $status,
                'admin_note' => $note,
                'updated_at' => $updated_at,
            ), array('id' => $id), array('%s','%s','%s'), array('%d'));
        } else {
            // Enforce the manager relationship in the same SQL statement as the
            // write. A PHP-fetched team list can become stale between checking
            // access and updating the report.
            $teams_table = $wpdb->prefix . 'hc_agent_team_members';
            if (!self::table_is_available($teams_table)) {
                self::set_flash('bug-reports', 'error', 'Team ownership data is unavailable. No report changes were made.');
                self::redirect('bug-reports');
            }
            $update_sql = "UPDATE ${table} AS r
                LEFT JOIN ${teams_table} AS tm ON tm.agent_id = r.user_id
                SET r.status = %s, r.admin_note = %s, r.updated_at = %s
                WHERE r.id = %d AND (r.user_id = %d OR tm.manager_id = %d)";
            $saved = $wpdb->query($wpdb->prepare(
                $update_sql,
                $status,
                $note,
                $updated_at,
                $id,
                $actor_id,
                $actor_id
            ));

            // A zero-row result can mean an unchanged form submission. Confirm
            // that the report is still in this manager's scope before treating
            // that no-op as a successful save.
            if ($saved === 0) {
                $still_authorized = $wpdb->get_var($wpdb->prepare(
                    "SELECT r.id FROM ${table} AS r
                    LEFT JOIN ${teams_table} AS tm ON tm.agent_id = r.user_id
                    WHERE r.id = %d AND (r.user_id = %d OR tm.manager_id = %d)
                    LIMIT 1",
                    $id,
                    $actor_id,
                    $actor_id
                ));
                if (!$still_authorized) {
                    $saved = false;
                    $failure_message = 'This report was reassigned or is no longer part of your team. No changes were made.';
                }
            }
        }
        self::set_flash('bug-reports', $saved === false ? 'error' : 'success', $saved === false ? $failure_message : 'Bug report status and internal note saved.');
        self::redirect('bug-reports');
    }

    public static function render_bug_reports() {
        if (!current_user_can('manage_options') && !(wp_get_current_user() && in_array('hc_support_manager', (array) wp_get_current_user()->roles, true))) {
            echo '<div class="hcp-notice hcp-notice-error" role="alert">A Support Manager or site administrator account is required.</div>';
            return;
        }
        global $wpdb;
        $table = $wpdb->prefix . 'hc_agent_bug_reports';
        echo self::user_flash('bug-reports');
        if (!self::table_is_available($table)) {
            echo '<div class="hcp-notice hcp-notice-error" role="alert">The existing Agent Desk bug-report service is not ready. No replacement table has been created.</div>';
            return;
        }
        $is_admin = current_user_can('manage_options');
        $team_ids = self::current_manager_team_ids();
        $status_raw = isset($_GET['status']) && is_scalar($_GET['status']) ? wp_unslash($_GET['status']) : 'open';
        $status_filter = sanitize_key($status_raw);
        if (!in_array($status_filter, array('open','new','in_review','resolved','all'), true)) $status_filter = 'open';
        $query_raw = isset($_GET['q']) && is_scalar($_GET['q']) ? wp_unslash($_GET['q']) : '';
        $query = sanitize_text_field($query_raw);
        $page_raw = isset($_GET['paged']) && is_scalar($_GET['paged']) ? wp_unslash($_GET['paged']) : 1;
        $page = max(1, absint($page_raw));
        $per_page = 25;

        // Apply manager scope and all filters in SQL before counting or paging.
        // This prevents unrelated teams' newest reports from displacing this
        // manager's reports before the old fixed result limit is reached.
        $where = array();
        $query_args = array();
        if (!$is_admin) {
            $report_scope = array_values(array_unique(array_filter(array_merge($team_ids, array(get_current_user_id())))));
            if ($report_scope) {
                $marks = implode(',', array_fill(0, count($report_scope), '%d'));
                $where[] = "r.user_id IN ({$marks})";
                $query_args = array_merge($query_args, $report_scope);
            } else {
                $where[] = '1=0';
            }
        }
        if ($status_filter === 'open') {
            $where[] = "r.status <> %s";
            $query_args[] = 'resolved';
        } elseif ($status_filter !== 'all') {
            $where[] = 'r.status = %s';
            $query_args[] = $status_filter;
        }
        if ($query !== '') {
            $like = '%' . $wpdb->esc_like($query) . '%';
            $where[] = "(CAST(r.id AS CHAR) LIKE %s OR r.title LIKE %s OR r.description LIKE %s OR u.display_name LIKE %s OR u.user_login LIKE %s OR u.user_email LIKE %s OR r.ticket_reference LIKE %s)";
            for ($i = 0; $i < 7; $i++) $query_args[] = $like;
        }
        $where_sql = $where ? implode(' AND ', $where) : '1=1';
        $join_sql = " FROM {$table} r LEFT JOIN {$wpdb->users} u ON u.ID=r.user_id";
        $count_sql = "SELECT COUNT(*)" . $join_sql . " WHERE {$where_sql}";
        $wpdb->last_error = '';
        $count_query = $query_args ? $wpdb->prepare($count_sql, $query_args) : $count_sql;
        $total_reports = (int) $wpdb->get_var($count_query);
        if (!empty($wpdb->last_error)) {
            echo '<div class="hcp-notice hcp-notice-error" role="alert">Bug reports could not be loaded because the database query failed. No records have been changed.</div>';
            return;
        }
        $total_pages = max(1, (int) ceil($total_reports / $per_page));
        $page = min($page, $total_pages);
        $offset = ($page - 1) * $per_page;
        $rows_sql = "SELECT r.*,u.display_name,u.user_email,u.user_login" . $join_sql . " WHERE {$where_sql} ORDER BY FIELD(r.status,'new','in_review','resolved'),r.created_at DESC,r.id DESC LIMIT %d OFFSET %d";
        $rows_args = array_merge($query_args, array($per_page, $offset));
        $wpdb->last_error = '';
        $rows = $wpdb->get_results($wpdb->prepare($rows_sql, $rows_args));
        if (!empty($wpdb->last_error) || !is_array($rows)) {
            echo '<div class="hcp-notice hcp-notice-error" role="alert">Bug reports could not be loaded because the database query failed. No records have been changed.</div>';
            return;
        }
        $reports = $rows;
        ?>
        <div class="hcp-content-intro"><div><span class="hcp-kicker">PRODUCT QUALITY</span><h2>Bug Reports</h2><p>Review reports submitted from the Agent Desk. Managers can access reports from their own direct-report agents; administrators can access all reports.</p></div><span class="hcp-status-pill"><i></i> <?php echo number_format_i18n($total_reports); ?> reports found · Page <?php echo (int) $page; ?> of <?php echo (int) $total_pages; ?></span></div>
        <form method="get" action="<?php echo esc_url(home_url('/control-panel/bug-reports/')); ?>" class="hcp-cp-filter">
            <label><span>Status</span><select name="status"><option value="open" <?php selected($status_filter,'open'); ?>>Open + In review</option><option value="new" <?php selected($status_filter,'new'); ?>>New</option><option value="in_review" <?php selected($status_filter,'in_review'); ?>>In review</option><option value="resolved" <?php selected($status_filter,'resolved'); ?>>Resolved</option><option value="all" <?php selected($status_filter,'all'); ?>>All reports</option></select></label>
            <label><span>Search reports</span><input type="search" name="q" value="<?php echo esc_attr($query); ?>" placeholder="Title, report ID, agent or ticket"></label>
            <button type="submit" class="hcp-small-button">Apply filters</button><a class="hcp-text-link" href="<?php echo esc_url(home_url('/control-panel/bug-reports/')); ?>">Clear</a>
        </form>
        <?php if (!$reports): ?><p class="hcp-empty-state">No bug reports match this view.</p><?php else: ?>
            <div class="hcp-cp-bug-list">
            <?php foreach ($reports as $report):
                $agent = $report->display_name ?: ($report->user_login ?: 'Former staff member');
                $page_url = (string) $report->page_url;
                $page_host = $page_url ? wp_parse_url($page_url, PHP_URL_HOST) : '';
                $site_host = wp_parse_url(home_url('/'), PHP_URL_HOST);
                if ($page_host && strtolower((string) $page_host) !== strtolower((string) $site_host)) $page_url = '';
            ?>
                <article class="hcp-surface hcp-cp-bug-card" id="bug-report-<?php echo (int) $report->id; ?>">
                    <header><div><span class="hcp-kicker">REPORT #<?php echo (int) $report->id; ?> · <?php echo esc_html(strtoupper((string) $report->report_type)); ?></span><h3><?php echo esc_html($report->title); ?></h3></div><span class="hcp-role-badge <?php echo $report->status === 'resolved' ? 'is-agent' : 'is-manager'; ?>"><?php echo esc_html(ucwords(str_replace('_',' ',(string) $report->status))); ?></span></header>
                    <div class="hcp-cp-bug-meta"><strong><?php echo esc_html($agent); ?></strong><span><?php echo esc_html((string) $report->user_email); ?></span><span><?php echo esc_html((string) $report->created_at); ?></span></div>
                    <p class="hcp-cp-bug-description"><?php echo nl2br(esc_html((string) $report->description)); ?></p>
                    <div class="hcp-cp-bug-context">
                        <?php if (!empty($report->ticket_reference)): ?><span>Ticket: <?php echo esc_html($report->ticket_reference); ?></span><?php endif; ?>
                        <?php if ($page_url): ?><a href="<?php echo esc_url($page_url); ?>" target="_blank" rel="noopener noreferrer">Open reported page</a><?php endif; ?>
                        <?php if (!empty($report->browser_info)): ?><span><?php echo esc_html($report->browser_info); ?></span><?php endif; ?>
                    </div>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hcp-cp-bug-update">
                        <input type="hidden" name="action" value="hc_cp_bug_report_action"><input type="hidden" name="report_id" value="<?php echo (int) $report->id; ?>"><?php wp_nonce_field('hc_cp_bug_report_action'); ?>
                        <label><span>Status</span><select name="status"><option value="new" <?php selected($report->status,'new'); ?>>New</option><option value="in_review" <?php selected($report->status,'in_review'); ?>>In review</option><option value="resolved" <?php selected($report->status,'resolved'); ?>>Resolved</option></select></label>
                        <label class="hcp-cp-bug-note"><span>Internal note (not shown to the reporting agent)</span><textarea name="admin_note" rows="2" maxlength="2000"><?php echo esc_textarea((string) $report->admin_note); ?></textarea></label>
                        <button type="submit" class="hcp-small-button">Save update</button>
                    </form>
                </article>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if ($total_pages > 1): ?>
            <nav class="hcp-cp-pagination" aria-label="Bug report pages">
                <span>Page <?php echo (int) $page; ?> of <?php echo (int) $total_pages; ?></span>
                <div>
                    <?php if ($page > 1): ?>
                        <a class="hcp-small-button" href="<?php echo esc_url(add_query_arg(array('status' => $status_filter, 'q' => $query, 'paged' => $page - 1), home_url('/control-panel/bug-reports/'))); ?>"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i> Previous</a>
                    <?php endif; ?>
                    <?php if ($page < $total_pages): ?>
                        <a class="hcp-small-button" href="<?php echo esc_url(add_query_arg(array('status' => $status_filter, 'q' => $query, 'paged' => $page + 1), home_url('/control-panel/bug-reports/'))); ?>">Next <i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
                    <?php endif; ?>
                </div>
            </nav>
        <?php endif; ?>
        <?php
    }


    /**
     * Aggregate overview activity from product-owned lifecycle timestamps.
     * last_activity/updated_at are intentionally not treated as resolution dates.
     */
    private static function overview_activity_trends($start_date, $end_date) {
        global $wpdb;
        $timezone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
        $start = new DateTimeImmutable($start_date . ' 00:00:00', $timezone);
        $end_exclusive = (new DateTimeImmutable($end_date . ' 00:00:00', $timezone))->modify('+1 day');
        $start_datetime = $start->format('Y-m-d H:i:s');
        $end_datetime = $end_exclusive->format('Y-m-d H:i:s');
        $series = array('created' => array(), 'resolved' => array());
        $cursor = $start;
        while ($cursor < $end_exclusive) {
            $day = $cursor->format('Y-m-d');
            $series['created'][$day] = array('helpcenter' => 0, 'hck' => 0);
            $series['resolved'][$day] = array('helpcenter' => 0, 'hck' => 0);
            $cursor = $cursor->modify('+1 day');
        }
        $available = array('helpcenter' => false, 'hck' => false);
        $load_product = static function($product, $table, $created_sql, $resolved_sql) use (&$series, &$available, $wpdb, $start_datetime, $end_datetime) {
            if (!self::table_is_available($table)) return;
            $wpdb->last_error = '';
            $created_rows = $wpdb->get_results($wpdb->prepare($created_sql, array($start_datetime, $end_datetime)), ARRAY_A);
            if ((string) $wpdb->last_error !== '' || !is_array($created_rows)) {
                error_log('[HelpCenter Control Panel] Overview creation trend unavailable for ' . $product . ': ' . (string) $wpdb->last_error);
                return;
            }
            foreach ($created_rows as $row) {
                $day = (string) ($row['bucket'] ?? '');
                if (isset($series['created'][$day])) $series['created'][$day][$product] = max(0, (int) ($row['total'] ?? 0));
            }
            $wpdb->last_error = '';
            $resolved_rows = $wpdb->get_results($wpdb->prepare($resolved_sql, array($start_datetime, $end_datetime)), ARRAY_A);
            if ((string) $wpdb->last_error !== '' || !is_array($resolved_rows)) {
                error_log('[HelpCenter Control Panel] Overview resolution trend unavailable for ' . $product . ': ' . (string) $wpdb->last_error);
                return;
            }
            foreach ($resolved_rows as $row) {
                $day = (string) ($row['bucket'] ?? '');
                if (isset($series['resolved'][$day])) $series['resolved'][$day][$product] = max(0, (int) ($row['total'] ?? 0));
            }
            $available[$product] = true;
        };

        $hc_table = $wpdb->prefix . 'hc_ai_escalations';
        $load_product(
            'helpcenter',
            $hc_table,
            "SELECT DATE(created_at) AS bucket,COUNT(*) AS total FROM {$hc_table} WHERE created_at>=%s AND created_at<%s GROUP BY DATE(created_at)",
            "SELECT DATE(CASE WHEN status='archived' THEN archived_at WHEN status='closed' THEN closed_at ELSE NULL END) AS bucket,COUNT(*) AS total
             FROM {$hc_table}
             WHERE ((status='closed' AND closed_at IS NOT NULL) OR (status='archived' AND archived_at IS NOT NULL))
               AND (CASE WHEN status='archived' THEN archived_at WHEN status='closed' THEN closed_at ELSE NULL END)>=%s
               AND (CASE WHEN status='archived' THEN archived_at WHEN status='closed' THEN closed_at ELSE NULL END)<%s
             GROUP BY DATE(CASE WHEN status='archived' THEN archived_at WHEN status='closed' THEN closed_at ELSE NULL END)"
        );

        $hck_table = $wpdb->prefix . 'hck_tickets';
        $hck_resolved_at = 'COALESCE(resolved_at,closed_at)';
        $load_product(
            'hck',
            $hck_table,
            "SELECT DATE(created_at) AS bucket,COUNT(*) AS total FROM {$hck_table}
             WHERE created_at>=%s AND created_at<%s AND (merged_into IS NULL OR merged_into=0)
             GROUP BY DATE(created_at)",
            "SELECT DATE({$hck_resolved_at}) AS bucket,COUNT(*) AS total FROM {$hck_table}
             WHERE status IN ('resolved','closed') AND {$hck_resolved_at} IS NOT NULL
               AND {$hck_resolved_at}>=%s AND {$hck_resolved_at}<%s
               AND (merged_into IS NULL OR merged_into=0)
             GROUP BY DATE({$hck_resolved_at})"
        );
        return array('series' => $series, 'available' => $available);
    }

    /**
     * Group the authorised agent directory by its existing manager relationship.
     * This is a display aggregation; the team table remains authoritative.
     */
    private static function overview_team_distribution($agents, $is_admin) {
        $teams = array();
        if (!$is_admin) {
            $viewer = wp_get_current_user();
            if ($viewer && $viewer->ID) {
                $teams[(int) $viewer->ID] = array(
                    'id' => (int) $viewer->ID,
                    'name' => (string) ($viewer->display_name ?: $viewer->user_login),
                    'agents' => 0, 'online' => 0, 'helpcenter' => 0, 'hck' => 0,
                    'helpcenter_known' => true, 'hck_known' => true,
                );
            }
        }
        if ($is_admin && class_exists('HC_Agent_Team_Management')) {
            foreach ((array) HC_Agent_Team_Management::get_manager_options(0, true) as $manager) {
                $manager_id = absint($manager['id'] ?? 0);
                if (!$manager_id) continue;
                $teams[$manager_id] = array(
                    'id' => $manager_id, 'name' => (string) ($manager['name'] ?? 'Manager'),
                    'agents' => 0, 'online' => 0, 'helpcenter' => 0, 'hck' => 0,
                    'helpcenter_known' => true, 'hck_known' => true,
                );
            }
        }
        foreach ((array) $agents as $agent) {
            $manager_id = absint($agent['manager_id'] ?? 0);
            $key = $manager_id ?: -1;
            if (!isset($teams[$key])) {
                $teams[$key] = array(
                    'id' => $manager_id,
                    'name' => $manager_id ? (string) ($agent['manager_name'] ?? 'Manager') : 'Unassigned',
                    'agents' => 0, 'online' => 0, 'helpcenter' => 0, 'hck' => 0,
                    'helpcenter_known' => true, 'hck_known' => true,
                );
            }
            $teams[$key]['agents']++;
            if (!empty($agent['online'])) $teams[$key]['online']++;
            if (!empty($agent['helpcenter_workload_available']) && is_numeric($agent['helpcenter_active'] ?? null)) {
                $teams[$key]['helpcenter'] += max(0, (int) $agent['helpcenter_active']);
            } else {
                $teams[$key]['helpcenter_known'] = false;
            }
            if (!empty($agent['hck_workload_available']) && is_numeric($agent['hck_active'] ?? null)) {
                $teams[$key]['hck'] += max(0, (int) $agent['hck_active']);
            } else {
                $teams[$key]['hck_known'] = false;
            }
        }
        uasort($teams, static function($a, $b) {
            if ((int) $a['agents'] !== (int) $b['agents']) return (int) $b['agents'] <=> (int) $a['agents'];
            return strcasecmp((string) $a['name'], (string) $b['name']);
        });
        return array_values($teams);
    }


    public static function render_overview() {
        if (!current_user_can('manage_options') && !(wp_get_current_user() && in_array('hc_support_manager', (array) wp_get_current_user()->roles, true))) {
            echo '<div class="hcp-notice hcp-notice-error" role="alert">A Support Manager or site administrator account is required.</div>';
            return;
        }
        global $wpdb;
        $is_admin = current_user_can('manage_options');
        $scope = $is_admin ? null : self::agent_directory_scope();
        $directory_available = class_exists('HC_Agent_Portal') && method_exists('HC_Agent_Portal','get_agent_directory_data');
        $directory = $directory_available ? HC_Agent_Portal::get_agent_directory_data($scope) : array();
        $agents = array_values(array_filter((array) ($directory['agents'] ?? array()), function($agent) {
            return ($agent['role'] ?? 'agent') === 'agent';
        }));
        $online = 0;
        $hc_active = 0; $hck_active = 0;
        $hc_unknown = !$agents; $hck_unknown = !$agents;
        $excluded_hc = 0; $excluded_hck = 0;
        foreach ($agents as $agent) {
            if (!empty($agent['online'])) $online++;
            if (!empty($agent['helpcenter_workload_available']) && is_numeric($agent['helpcenter_active'] ?? null)) $hc_active += (int) $agent['helpcenter_active'];
            else $hc_unknown = true;
            if (!empty($agent['hck_workload_available']) && is_numeric($agent['hck_active'] ?? null)) $hck_active += (int) $agent['hck_active'];
            else $hck_unknown = true;
            if (!empty($agent['queue']['helpcenter']['excluded'])) $excluded_hc++;
            if (!empty($agent['queue']['hck']['excluded'])) $excluded_hck++;
        }

        $timezone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
        $today = new DateTimeImmutable(wp_date('Y-m-d'), $timezone);
        $period = isset($_GET['period']) && !is_array($_GET['period']) ? sanitize_key(wp_unslash($_GET['period'])) : 'month';
        if (!in_array($period, array('today', 'week', 'month', 'custom'), true)) $period = 'month';
        $filter_notice = '';
        $start_date = $today->modify('first day of this month')->format('Y-m-d');
        $end_date = $today->format('Y-m-d');
        if ($period === 'today') {
            $start_date = $end_date;
        } elseif ($period === 'week') {
            $start_date = $today->modify('monday this week')->format('Y-m-d');
        } elseif ($period === 'custom') {
            $raw_start = isset($_GET['start_date']) && !is_array($_GET['start_date']) ? sanitize_text_field(wp_unslash($_GET['start_date'])) : '';
            $raw_end = isset($_GET['end_date']) && !is_array($_GET['end_date']) ? sanitize_text_field(wp_unslash($_GET['end_date'])) : '';
            $custom_start = DateTimeImmutable::createFromFormat('!Y-m-d', $raw_start, $timezone);
            $custom_end = DateTimeImmutable::createFromFormat('!Y-m-d', $raw_end, $timezone);
            $valid_start = $custom_start && $custom_start->format('Y-m-d') === $raw_start;
            $valid_end = $custom_end && $custom_end->format('Y-m-d') === $raw_end;
            if ($valid_start && $valid_end && $custom_start <= $custom_end && $custom_start->diff($custom_end)->days <= 365) {
                $start_date = $custom_start->format('Y-m-d');
                $end_date = ($custom_end > $today ? $today : $custom_end)->format('Y-m-d');
                if ($start_date > $end_date) {
                    $period = 'month';
                    $start_date = $today->modify('first day of this month')->format('Y-m-d');
                    $end_date = $today->format('Y-m-d');
                    $filter_notice = 'The selected range is in the future. Showing this month instead.';
                }
            } else {
                $period = 'month';
                $start_date = $today->modify('first day of this month')->format('Y-m-d');
                $end_date = $today->format('Y-m-d');
                $filter_notice = 'Choose a valid date range of no more than 366 days.';
            }
        }

        $trends = self::overview_activity_trends($start_date, $end_date);
        $trend_series = (array) ($trends['series'] ?? array());
        $trend_available = (array) ($trends['available'] ?? array());
        $team_distribution = self::overview_team_distribution($agents, $is_admin);
        $staff_snapshot = $agents;
        usort($staff_snapshot, static function($a, $b) {
            $a_online = !empty($a['online']) ? 1 : 0;
            $b_online = !empty($b['online']) ? 1 : 0;
            if ($a_online !== $b_online) return $b_online <=> $a_online;
            $a_load = (is_numeric($a['helpcenter_active'] ?? null) ? (int) $a['helpcenter_active'] : 0)
                + (is_numeric($a['hck_active'] ?? null) ? (int) $a['hck_active'] : 0);
            $b_load = (is_numeric($b['helpcenter_active'] ?? null) ? (int) $b['helpcenter_active'] : 0)
                + (is_numeric($b['hck_active'] ?? null) ? (int) $b['hck_active'] : 0);
            if ($a_load !== $b_load) return $b_load <=> $a_load;
            return strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
        });
        $max_team_agents = 1;
        foreach ($team_distribution as $team) $max_team_agents = max($max_team_agents, (int) ($team['agents'] ?? 0));

        $manager_count = $is_admin
            ? (class_exists('HC_Agent_Team_Management') ? count(HC_Agent_Team_Management::get_manager_options(0,true)) : 0)
            : 1;
        $reports_table = $wpdb->prefix . 'hc_agent_bug_reports';
        $open_reports = null;
        $recent_reports = array();
        if (self::table_is_available($reports_table)) {
            if ($is_admin) {
                $open_reports = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$reports_table} WHERE status<>'resolved'");
                $recent_reports = $wpdb->get_results("SELECT r.*,u.display_name,u.user_email FROM {$reports_table} r LEFT JOIN {$wpdb->users} u ON u.ID=r.user_id ORDER BY FIELD(r.status,'new','in_review','resolved'),r.created_at DESC LIMIT 5");
            } else {
                $team_ids = self::current_manager_team_ids();
                $team_ids[] = get_current_user_id();
                $team_ids = array_values(array_unique(array_filter(array_map('absint', $team_ids))));
                if ($team_ids) {
                    $marks = implode(',', array_fill(0,count($team_ids),'%d'));
                    $sql = $wpdb->prepare("SELECT COUNT(*) FROM {$reports_table} WHERE status<>'resolved' AND user_id IN ({$marks})", $team_ids);
                    $open_reports = (int) $wpdb->get_var($sql);
                    $sql = $wpdb->prepare("SELECT r.*,u.display_name,u.user_email FROM {$reports_table} r LEFT JOIN {$wpdb->users} u ON u.ID=r.user_id WHERE r.user_id IN ({$marks}) ORDER BY FIELD(r.status,'new','in_review','resolved'),r.created_at DESC LIMIT 5", $team_ids);
                    $recent_reports = $wpdb->get_results($sql);
                } else {
                    $open_reports = 0;
                }
            }
        }
        $announcements_table = $wpdb->prefix . 'hc_agent_announcements';
        $reads_table = $wpdb->prefix . 'hc_agent_announcement_reads';
        $recent_announcements = array();
        $unread_announcements = null;
        $announcement_data_available = false;
        if (self::table_is_available($announcements_table) && self::table_is_available($reads_table)) {
            $announcement_recipient_scope = array_values(array_unique(array_filter(array_merge(
                self::current_manager_team_ids(),
                array(get_current_user_id())
            ))));
            $announcement_visibility = array("a.audience='all'", 'a.created_by=%d');
            $announcement_args = array(current_time('mysql'), get_current_user_id());
            foreach ($announcement_recipient_scope as $recipient_id) {
                $announcement_visibility[] = "FIND_IN_SET(%d, REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(a.recipient_ids, ';', ','), ' ', ','), CHAR(9), ','), CHAR(10), ','), CHAR(13), ',')) > 0";
                $announcement_args[] = $recipient_id;
            }
            $announcement_where = "a.status='published' AND (a.expires_at IS NULL OR a.expires_at>%s) AND (" . implode(' OR ', $announcement_visibility) . ")";

            $unread_sql = "SELECT COUNT(*) FROM {$announcements_table} a WHERE {$announcement_where} AND NOT EXISTS (SELECT 1 FROM {$reads_table} r WHERE r.announcement_id=a.id AND r.user_id=%d)";
            $unread_args = array_merge($announcement_args, array(get_current_user_id()));
            $wpdb->last_error = '';
            $unread_result = $wpdb->get_var($wpdb->prepare($unread_sql, $unread_args));
            $unread_error = (string) $wpdb->last_error;

            $recent_sql = "SELECT a.*,(SELECT r.read_at FROM {$reads_table} r WHERE r.announcement_id=a.id AND r.user_id=%d LIMIT 1) AS read_at FROM {$announcements_table} a WHERE {$announcement_where} ORDER BY a.published_at DESC,a.id DESC LIMIT 5";
            $recent_args = array_merge(array(get_current_user_id()), $announcement_args);
            $wpdb->last_error = '';
            $recent_rows = $wpdb->get_results($wpdb->prepare($recent_sql, $recent_args));
            $recent_error = (string) $wpdb->last_error;

            if ($unread_error === '' && $recent_error === '' && $unread_result !== null && is_array($recent_rows)) {
                $unread_announcements = (int) $unread_result;
                $recent_announcements = $recent_rows;
                $announcement_data_available = true;
            } else {
                error_log('[HelpCenter Control Panel] Could not load Overview announcement metrics: ' . ($unread_error ?: $recent_error ?: 'The query returned an incomplete result.'));
            }
        }

        $hc_value = $hc_unknown ? ($hc_active ? $hc_active . ' known' : 'Unavailable') : (string) $hc_active;
        $hck_value = $hck_unknown ? ($hck_active ? $hck_active . ' known' : 'Unavailable') : (string) $hck_active;
        $range_label = wp_date(get_option('date_format') ?: 'M j, Y', (new DateTimeImmutable($start_date, $timezone))->getTimestamp())
            . ' – ' . wp_date(get_option('date_format') ?: 'M j, Y', (new DateTimeImmutable($end_date, $timezone))->getTimestamp());
        $chart_days = array_keys((array) ($trend_series['created'] ?? array()));
        $render_trend_chart = static function($title, $metric) use ($chart_days, $trend_series, $trend_available, $range_label) {
            $rows = (array) ($trend_series[$metric] ?? array());
            $max_value = 0;
            foreach ($rows as $counts) $max_value = max($max_value, (int) ($counts['helpcenter'] ?? 0), (int) ($counts['hck'] ?? 0));
            $product_data_available = !empty($trend_available['helpcenter']) || !empty($trend_available['hck']);
            ob_start();
            ?>
            <section class="hcp-surface hcp-cp-trend-card">
                <div class="hcp-cp-trend-heading"><div><h3><?php echo esc_html($title); ?></h3><p><?php echo esc_html($range_label); ?></p></div><strong><?php
                    $sum = 0;
                    foreach ($rows as $counts) $sum += (int) ($counts['helpcenter'] ?? 0) + (int) ($counts['hck'] ?? 0);
                    echo number_format_i18n($sum);
                ?></strong></div>
                <?php if (!$product_data_available): ?>
                    <p class="hcp-empty-state">Trend data is currently unavailable.</p>
                <?php else: ?>
                    <div class="hcp-cp-chart-legend">
                        <?php if (!empty($trend_available['helpcenter'])): ?><span><i class="hcp-cp-legend-hc"></i> HelpCenter</span><?php endif; ?>
                        <?php if (!empty($trend_available['hck'])): ?><span><i class="hcp-cp-legend-hck"></i> HCK Tickets</span><?php endif; ?>
                    </div>
                    <div class="hcp-cp-bar-chart" role="img" aria-label="<?php echo esc_attr($title . ' per day from ' . $range_label); ?>">
                        <?php foreach ($chart_days as $index => $day):
                            $counts = (array) ($rows[$day] ?? array());
                            $hc_count = (int) ($counts['helpcenter'] ?? 0);
                            $hck_count = (int) ($counts['hck'] ?? 0);
                            $hc_height = $max_value > 0 && !empty($trend_available['helpcenter']) ? max(0, (int) round(($hc_count / $max_value) * 100)) : 0;
                            $hck_height = $max_value > 0 && !empty($trend_available['hck']) ? max(0, (int) round(($hck_count / $max_value) * 100)) : 0;
                            $label_date = new DateTimeImmutable($day, new DateTimeZone('UTC'));
                            $show_label = $index === 0 || $index === count($chart_days) - 1 || $label_date->format('N') === '1';
                        ?>
                            <div class="hcp-cp-chart-day" title="<?php echo esc_attr($day . ' · HelpCenter ' . $hc_count . ' · HCK ' . $hck_count); ?>">
                                <div class="hcp-cp-chart-bars">
                                    <?php if (!empty($trend_available['helpcenter'])): ?><span class="hcp-cp-chart-bar hcp-cp-chart-hc" style="height:<?php echo $hc_height; ?>%" aria-hidden="true"></span><?php endif; ?>
                                    <?php if (!empty($trend_available['hck'])): ?><span class="hcp-cp-chart-bar hcp-cp-chart-hck" style="height:<?php echo $hck_height; ?>%" aria-hidden="true"></span><?php endif; ?>
                                </div>
                                <small><?php echo $show_label ? esc_html(wp_date('M j', strtotime($day . ' 12:00:00'))) : ''; ?></small>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <p class="hcp-cp-chart-footnote">Daily totals · Hover a day to see product counts.</p>
                <?php endif; ?>
            </section>
            <?php
            return (string) ob_get_clean();
        };
        ?>
        <div class="hcp-content-intro"><div><span class="hcp-kicker">MANAGEMENT OVERVIEW</span><h2><?php echo $is_admin ? 'Platform overview' : 'Your team overview'; ?></h2><p><?php echo $is_admin ? 'Current support staff, team distribution, separate product workloads and historical ticket activity.' : 'A manager-scoped view of your direct-report team and its operational workload.'; ?></p></div><span class="hcp-status-pill"><i></i> Live staff data</span></div>
        <section class="hcp-cp-overview-filterbar" aria-label="Overview date filters">
            <div><strong>Activity period</strong><small>Ticket creation and recorded resolution dates</small></div>
            <form method="get" action="<?php echo esc_url(home_url('/control-panel/')); ?>">
                <label><span>Range</span><select name="period">
                    <option value="today" <?php selected($period, 'today'); ?>>Today</option>
                    <option value="week" <?php selected($period, 'week'); ?>>This week</option>
                    <option value="month" <?php selected($period, 'month'); ?>>This month</option>
                    <option value="custom" <?php selected($period, 'custom'); ?>>Custom range</option>
                </select></label>
                <label><span>From</span><input type="date" name="start_date" value="<?php echo esc_attr($start_date); ?>"></label>
                <label><span>To</span><input type="date" name="end_date" value="<?php echo esc_attr($end_date); ?>"></label>
                <button type="submit" class="hcp-small-button"><i class="fa-solid fa-filter" aria-hidden="true"></i> Apply</button>
            </form>
        </section>
        <?php if ($filter_notice !== ''): ?><p class="hcp-cp-filter-notice" role="status"><?php echo esc_html($filter_notice); ?></p><?php endif; ?>
        <div class="hcp-stat-grid hcp-cp-overview-stats">
            <?php foreach (array(
                array('Support agents','fa-users',count($agents),'Accounts in this view'),
                array('Online agents','fa-user-check',$online,'Presence from the existing heartbeat service'),
                array('Manager teams','fa-diagram-project',$manager_count,$is_admin ? 'Existing manager ownership groups' : 'Your manager team'),
                array('Open bug reports','fa-bug',$open_reports === null ? 'Unavailable' : $open_reports,'New and in-review reports'),
            ) as $card): ?>
                <article class="hcp-stat-card"><div class="hcp-stat-top"><span><?php echo esc_html($card[0]); ?></span><span class="hcp-stat-icon"><i class="fa-solid <?php echo esc_attr($card[1]); ?>" aria-hidden="true"></i></span></div><div class="hcp-stat-value"><?php echo esc_html((string) $card[2]); ?></div><div class="hcp-stat-note"><?php echo esc_html($card[3]); ?></div></article>
            <?php endforeach; ?>
        </div>
        <div class="hcp-cp-overview-workload">
            <section class="hcp-surface"><span class="hcp-kicker">HELP CENTER</span><h3><?php echo esc_html($hc_value); ?></h3><p>Active HelpCenter conversations<?php echo $hc_unknown ? ' · some workload data is unavailable' : ''; ?></p></section>
            <section class="hcp-surface"><span class="hcp-kicker">HCK TICKETS</span><h3><?php echo esc_html($hck_value); ?></h3><p>Active HCK tickets<?php echo $hck_unknown ? ' · some workload data is unavailable' : ''; ?></p></section>
            <section class="hcp-surface"><span class="hcp-kicker">QUEUE PARTICIPATION</span><h3><?php echo (int) $excluded_hc; ?> / <?php echo (int) $excluded_hck; ?></h3><p>Agents excluded from HelpCenter / HCK assignment queues respectively.</p></section>
        </div>
        <div class="hcp-cp-overview-chart-grid">
            <?php echo $render_trend_chart('Tickets & conversations created', 'created'); ?>
            <?php echo $render_trend_chart('Tickets & conversations resolved', 'resolved'); ?>
        </div>
        <section class="hcp-surface hcp-cp-team-distribution">
            <div class="hcp-section-heading"><div><h3><?php echo $is_admin ? 'Team distribution' : 'Your team distribution'; ?></h3><p>Support agents grouped by their current manager relationship.</p></div><a class="hcp-text-link" href="<?php echo esc_url(home_url('/control-panel/teams-and-management/managers/')); ?>">Manage teams</a></div>
            <?php if (!$team_distribution): ?>
                <p class="hcp-empty-state">No support-agent team distribution is available in this view.</p>
            <?php else: ?>
                <div class="hcp-cp-team-list">
                    <?php foreach (array_slice($team_distribution, 0, $is_admin ? 12 : 1) as $team):
                        $team_width = max(0, min(100, (int) round(((int) $team['agents'] / $max_team_agents) * 100)));
                        $team_url = !empty($team['id']) ? home_url('/control-panel/teams-and-management/managers/' . (int) $team['id'] . '/') : home_url('/control-panel/agent-directory/');
                    ?>
                        <a class="hcp-cp-team-row" href="<?php echo esc_url($team_url); ?>">
                            <span class="hcp-cp-team-name"><strong><?php echo esc_html($team['name']); ?></strong><small><?php echo (int) $team['agents']; ?> agents · <?php echo (int) $team['online']; ?> online</small></span>
                            <span class="hcp-cp-team-track"><i style="width:<?php echo $team_width; ?>%"></i></span>
                            <span class="hcp-cp-team-workload"><small>HC</small><strong><?php echo !empty($team['helpcenter_known']) ? (int) $team['helpcenter'] : '—'; ?></strong><small>HCK</small><strong><?php echo !empty($team['hck_known']) ? (int) $team['hck'] : '—'; ?></strong></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <section class="hcp-surface hcp-cp-staff-snapshot">
            <div class="hcp-section-heading"><div><h3>Staff workload snapshot</h3><p>Current online state and independent product workloads for the staff in your authorised view.</p></div><a class="hcp-text-link" href="<?php echo esc_url(home_url('/control-panel/agent-directory/')); ?>">Open Agent Directory</a></div>
            <?php if (!$staff_snapshot): ?>
                <p class="hcp-empty-state">No support agents are available in this view.</p>
            <?php else: ?>
                <div class="hcp-cp-staff-list">
                    <?php foreach (array_slice($staff_snapshot, 0, 10) as $staff):
                        $staff_profile_url = home_url('/control-panel/agent-directory/' . (int) $staff['id'] . '/');
                        $staff_online = !empty($staff['online']);
                    ?>
                        <a class="hcp-cp-staff-row" href="<?php echo esc_url($staff_profile_url); ?>">
                            <span class="hcp-cp-staff-person"><strong><?php echo esc_html($staff['name'] ?? 'Support agent'); ?></strong><small><?php echo esc_html($staff['manager_name'] ?? 'No manager assigned'); ?></small></span>
                            <em class="<?php echo $staff_online ? 'is-online' : 'is-offline'; ?>"><?php echo $staff_online ? 'Online' : 'Offline'; ?></em>
                            <span class="hcp-cp-staff-product"><small>HelpCenter</small><strong><?php echo !empty($staff['helpcenter_workload_available']) ? (int) $staff['helpcenter_active'] : '—'; ?></strong></span>
                            <span class="hcp-cp-staff-product"><small>HCK</small><strong><?php echo !empty($staff['hck_workload_available']) ? (int) $staff['hck_active'] : '—'; ?></strong></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <div class="hcp-cp-overview-columns">
            <section class="hcp-surface">
                <div class="hcp-section-heading"><div><h3>Recent bug reports</h3><p>Reports visible in your administrator or manager scope.</p></div><a class="hcp-text-link" href="<?php echo esc_url(home_url('/control-panel/bug-reports/')); ?>">View all</a></div>
                <?php if (!$recent_reports): ?><p class="hcp-empty-state">No recent bug reports in this view.</p><?php else: ?>
                    <div class="hcp-cp-overview-list"><?php foreach ($recent_reports as $report): ?><a href="<?php echo esc_url(home_url('/control-panel/bug-reports/?status=all&q=' . rawurlencode((string) $report->id))); ?>"><span><strong><?php echo esc_html($report->title); ?></strong><small>#<?php echo (int) $report->id; ?> · <?php echo esc_html($report->display_name ?: 'Former staff member'); ?> · <?php echo esc_html($report->created_at); ?></small></span><em><?php echo esc_html(ucwords(str_replace('_',' ',(string) $report->status))); ?></em></a><?php endforeach; ?></div>
                <?php endif; ?>
            </section>
            <section class="hcp-surface">
                <div class="hcp-section-heading"><div><h3>Latest announcements</h3><p><?php echo $announcement_data_available ? (int) $unread_announcements : 'Unavailable'; ?> unread for your account.</p></div><a class="hcp-text-link" href="<?php echo esc_url(home_url('/control-panel/announcements/')); ?>">Open announcements</a></div>
                <?php if (!$announcement_data_available): ?><p class="hcp-empty-state">Announcement information is currently unavailable.</p><?php elseif (!$recent_announcements): ?><p class="hcp-empty-state">No current announcements.</p><?php else: ?>
                    <div class="hcp-cp-overview-list"><?php foreach ($recent_announcements as $announcement): ?><div><span><strong><?php echo esc_html($announcement->title); ?></strong><small><?php echo esc_html($announcement->published_at); ?> · <?php echo esc_html(ucfirst((string) $announcement->severity)); ?></small></span><em><?php echo esc_html($announcement->read_at ? 'Read' : 'Unread'); ?></em></div><?php endforeach; ?></div>
                <?php endif; ?>
            </section>
        </div>
        <section class="hcp-cp-quick-links">
            <a href="<?php echo esc_url(home_url('/control-panel/agent-directory/')); ?>"><i class="fa-solid fa-users" aria-hidden="true"></i><span><strong>Agent Directory</strong><small>Presence and separate product capacity</small></span><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            <a href="<?php echo esc_url(home_url('/control-panel/teams-and-management/managers/')); ?>"><i class="fa-solid fa-diagram-project" aria-hidden="true"></i><span><strong>Teams & Management</strong><small>Manager ownership and team workload</small></span><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            <?php if (current_user_can('manage_options')): ?>
            <a href="<?php echo esc_url(home_url('/control-panel/settings/general/')); ?>"><i class="fa-solid fa-sliders" aria-hidden="true"></i><span><strong>Control Panel Settings</strong><small>Assignment, notifications and security</small></span><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            <?php endif; ?>
        </section>
        <?php
    }

    public static function render_create_agent() {
        if (!current_user_can('manage_options')) {
            echo '<div class="hcp-notice hcp-notice-error" role="alert">Administrator access is required to create support accounts.</div>';
            return;
        }
        $manager_options = class_exists('HC_Agent_Team_Management')
            ? HC_Agent_Team_Management::get_manager_options()
            : array();
        $default_capacity = class_exists('HC_Core')
            ? max(1, min(500, absint(HC_Core::get_setting('hc_ai_support_default_workload_capacity', '1')) ?: 1))
            : 1;
        echo self::user_flash('create-account');
        ?>
        <section class="hcp-form-card">
            <div class="hcp-form-heading">
                <span class="hcp-form-icon"><i class="fa-solid fa-user-plus" aria-hidden="true"></i></span>
                <div><h3>Create a Support Agent</h3><p>Create one restricted support account and assign it to exactly one manager. Create manager accounts in Managers List; manage role changes in Users &amp; Roles.</p></div>
            </div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hcp-standard-form">
                <input type="hidden" name="action" value="hc_cp_create_agent">
                <?php wp_nonce_field('hc_cp_create_agent'); ?>
                <div class="hcp-form-grid">
                    <label><span>Agent full name</span><input type="text" name="name" maxlength="120" autocomplete="name" required></label>
                    <label><span>Work email address</span><input type="email" name="email" maxlength="190" autocomplete="email" required></label>
                    <label class="hcp-form-wide"><span>Assign Manager <strong aria-hidden="true">*</strong></span>
                        <select name="manager_id" required>
                            <option value="">Select the agent's manager</option>
                            <?php foreach ($manager_options as $manager): ?>
                                <option value="<?php echo (int) $manager['id']; ?>"><?php echo esc_html($manager['name']); ?><?php echo ($manager['role'] ?? '') === 'administrator' ? ' · Administrator fallback' : ''; ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small>Every agent must have one active manager. If no Support Manager exists, an administrator is offered as the fallback.</small>
                    </label>
                </div>
                <div class="hcp-form-foot">
                    <span><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> WordPress creates a restricted Support Agent role. The HCK Ticket workload limit remains separate.</span>
                    <button type="submit" class="hcp-primary-button"><i class="fa-solid fa-user-check" aria-hidden="true"></i> Create Agent</button>
                </div>
            </form>
            <p class="hcp-form-note">The login ID and secure temporary password are generated automatically. Login details are sent to the work email using the existing HelpCenter invitation template.</p>
            <p class="hcp-form-note">Current default HelpCenter conversation capacity: <strong><?php echo (int) $default_capacity; ?></strong>. This can be managed separately in the Agent Directory.</p>
        </section>
        <?php
    }

    public static function render_users_and_roles() {
        if (!current_user_can('manage_options')) {
            echo '<div class="hcp-notice hcp-notice-error" role="alert">Only a site administrator can manage WordPress users and support roles.</div>';
            return;
        }

        echo self::user_flash('users-and-roles');
        $wp_roles = wp_roles();
        $available_roles = is_object($wp_roles) ? (array) $wp_roles->roles : array();
        $search = isset($_GET['s']) && !is_array($_GET['s'])
            ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        $role_filter = isset($_GET['role']) && !is_array($_GET['role'])
            ? sanitize_key(wp_unslash($_GET['role'])) : '';
        if ($role_filter !== '' && !isset($available_roles[$role_filter])) $role_filter = '';

        $sort_options = array(
            'user_login' => 'Username',
            'display_name' => 'Name',
            'user_email' => 'Email',
            'user_registered' => 'Registration date',
            'id' => 'User ID',
        );
        $sort_by = isset($_GET['orderby']) && !is_array($_GET['orderby'])
            ? sanitize_key(wp_unslash($_GET['orderby'])) : 'user_login';
        if (!isset($sort_options[$sort_by])) $sort_by = 'user_login';
        $sort_order = isset($_GET['order']) && !is_array($_GET['order'])
            ? strtoupper(sanitize_text_field(wp_unslash($_GET['order']))) : 'ASC';
        if (!in_array($sort_order, array('ASC', 'DESC'), true)) $sort_order = 'ASC';

        $per_page = 25;
        $current_page = max(1, absint($_GET['user_page'] ?? 1));
        $query_args = array(
            'number' => $per_page,
            'paged' => $current_page,
            'orderby' => $sort_by === 'id' ? 'ID' : $sort_by,
            'order' => $sort_order,
            'count_total' => true,
        );
        if ($search !== '') {
            $query_args['search'] = '*' . $search . '*';
            $query_args['search_columns'] = array('user_login', 'user_nicename', 'user_email', 'display_name');
        }
        if ($role_filter !== '') $query_args['role__in'] = array($role_filter);

        $users_query = new WP_User_Query($query_args);
        $users = (array) $users_query->get_results();
        $total_users = max(0, (int) $users_query->get_total());
        $total_pages = max(1, (int) ceil($total_users / $per_page));
        if ($current_page > $total_pages) {
            $current_page = $total_pages;
            $query_args['paged'] = $current_page;
            $users_query = new WP_User_Query($query_args);
            $users = (array) $users_query->get_results();
        }
        $role_counts = count_users();
        $role_counts = is_array($role_counts) ? $role_counts : array();
        $counts_by_role = (array) ($role_counts['avail_roles'] ?? array());
        $agent_count = max(0, (int) ($counts_by_role['hc_support_agent'] ?? 0));
        $manager_count = max(0, (int) ($counts_by_role['hc_support_manager'] ?? 0));
        $all_user_count = max($total_users, (int) ($role_counts['total_users'] ?? $total_users));

        $support_ids = array();
        foreach ($users as $user) {
            if (!$user instanceof WP_User) continue;
            $roles = (array) $user->roles;
            if (in_array('hc_support_agent', $roles, true) || in_array('hc_support_manager', $roles, true)) {
                $support_ids[] = (int) $user->ID;
            }
        }
        $manager_map = class_exists('HC_Agent_Team_Management')
            ? HC_Agent_Team_Management::manager_assignments_for_users($support_ids)
            : array();

        $list_url = home_url('/control-panel/users-and-roles/');
        $filter_args = array(
            's' => $search,
            'role' => $role_filter,
            'orderby' => $sort_by,
            'order' => $sort_order,
        );
        $page_url = static function($page_number) use ($list_url, $filter_args) {
            return add_query_arg(array_merge($filter_args, array('user_page' => max(1, absint($page_number)))), $list_url);
        };
        ?>
        <div class="hcp-role-summary">
            <article><span>All WordPress Users</span><strong><?php echo number_format_i18n($all_user_count); ?></strong><small>Every registered account, across all roles</small></article>
            <article><span>Support Managers</span><strong><?php echo number_format_i18n($manager_count); ?></strong><small>Dedicated support team managers</small></article>
            <article><span>Support Agents</span><strong><?php echo number_format_i18n($agent_count); ?></strong><small>Restricted support workspace accounts</small></article>
        </div>

        <section class="hcp-surface hcp-role-directory hcp-wp-user-directory">
            <div class="hcp-role-directory-head">
                <div><h3>WordPress Users</h3><p>All WordPress accounts are listed here, including administrators, managers, support agents, customers and other roles. Support role controls appear only for dedicated Support Agent and Support Manager accounts. Administrator accounts remain separate and are never demoted by these controls.</p></div>
                <span class="hcp-status-pill"><i></i> <?php echo number_format_i18n($total_users); ?> matching users</span>
            </div>

            <div class="hcp-wp-user-toolbar">
                <div class="hcp-wp-user-views" aria-label="User role filters">
                    <a href="<?php echo esc_url(add_query_arg(array('s' => $search, 'orderby' => $sort_by, 'order' => $sort_order), $list_url)); ?>" class="<?php echo $role_filter === '' ? 'is-active' : ''; ?>">All <strong><?php echo number_format_i18n($all_user_count); ?></strong></a>
                    <a href="<?php echo esc_url(add_query_arg(array('role' => 'hc_support_agent', 's' => $search, 'orderby' => $sort_by, 'order' => $sort_order), $list_url)); ?>" class="<?php echo $role_filter === 'hc_support_agent' ? 'is-active' : ''; ?>">Support Agents <strong><?php echo number_format_i18n($agent_count); ?></strong></a>
                    <a href="<?php echo esc_url(add_query_arg(array('role' => 'hc_support_manager', 's' => $search, 'orderby' => $sort_by, 'order' => $sort_order), $list_url)); ?>" class="<?php echo $role_filter === 'hc_support_manager' ? 'is-active' : ''; ?>">Support Managers <strong><?php echo number_format_i18n($manager_count); ?></strong></a>
                </div>

                <form method="get" action="<?php echo esc_url($list_url); ?>" class="hcp-wp-user-filters">
                    <label><span>Search users</span><input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Username, name or email"></label>
                    <label><span>Filter by role</span><select name="role"><option value="">All roles</option>
                        <?php foreach ($available_roles as $role_key => $role_data): ?>
                            <option value="<?php echo esc_attr($role_key); ?>" <?php selected($role_filter, $role_key); ?>><?php echo esc_html((string) ($role_data['name'] ?? $role_key)); ?></option>
                        <?php endforeach; ?>
                    </select></label>
                    <label><span>Sort by</span><select name="orderby">
                        <?php foreach ($sort_options as $sort_key => $sort_label): ?>
                            <option value="<?php echo esc_attr($sort_key); ?>" <?php selected($sort_by, $sort_key); ?>><?php echo esc_html($sort_label); ?></option>
                        <?php endforeach; ?>
                    </select></label>
                    <label><span>Order</span><select name="order"><option value="ASC" <?php selected($sort_order, 'ASC'); ?>>Ascending</option><option value="DESC" <?php selected($sort_order, 'DESC'); ?>>Descending</option></select></label>
                    <button type="submit" class="hcp-small-button"><i class="fa-solid fa-filter" aria-hidden="true"></i> Apply</button>
                    <a class="hcp-clear-filters" href="<?php echo esc_url($list_url); ?>">Reset</a>
                </form>
            </div>

            <?php if (!$users): ?>
                <p class="hcp-empty-state">No WordPress users match these filters.</p>
            <?php else: ?>
                <div class="hcp-role-table-wrap hcp-wp-user-table-wrap">
                    <table class="hcp-role-table hcp-wp-user-table">
                        <thead><tr><th>Username</th><th>Name</th><th>Email</th><th>Role(s)</th><th>Manager / Team</th><th>Registered</th><th>Support actions</th></tr></thead>
                        <tbody>
                        <?php foreach ($users as $user):
                            if (!$user instanceof WP_User) continue;
                            $user_id = (int) $user->ID;
                            $roles = array_values(array_filter(array_map('sanitize_key', (array) $user->roles)));
                            $role_labels = array();
                            foreach ($roles as $role_key) {
                                $role_labels[] = (string) ($available_roles[$role_key]['name'] ?? ucwords(str_replace('_', ' ', $role_key)));
                            }
                            $is_agent = in_array('hc_support_agent', $roles, true);
                            $is_manager = in_array('hc_support_manager', $roles, true);
                            $is_protected_user = in_array('administrator', $roles, true);
                            $can_change_support_role = !$is_protected_user && ($is_agent xor $is_manager);
                            $manager_id = (int) ($manager_map[$user_id] ?? 0);
                            $manager_user = $manager_id ? get_userdata($manager_id) : false;
                            $reports = $is_manager && class_exists('HC_Agent_Team_Management')
                                ? HC_Agent_Team_Management::agents_for_manager($user_id)
                                : array();
                            $replacement_options = $is_manager && class_exists('HC_Agent_Team_Management')
                                ? HC_Agent_Team_Management::get_manager_options($user_id, true)
                                : array();
                            $registered = !empty($user->user_registered)
                                ? mysql2date(get_option('date_format'), $user->user_registered)
                                : 'Not recorded';
                        ?>
                            <tr>
                                <td><div class="hcp-wp-user-identity"><?php echo get_avatar($user_id, 34, '', '', array('class' => 'hcp-wp-user-avatar')); ?><span><a href="<?php echo esc_url(get_edit_user_link($user_id)); ?>"><strong><?php echo esc_html($user->user_login); ?></strong></a><small>#<?php echo $user_id; ?></small></span></div></td>
                                <td><?php echo esc_html($user->display_name ?: '—'); ?></td>
                                <td><a href="<?php echo esc_url('mailto:' . $user->user_email); ?>"><?php echo esc_html($user->user_email ?: '—'); ?></a></td>
                                <td><div class="hcp-wp-user-roles"><?php foreach ($role_labels as $index => $role_label): ?><span class="hcp-role-badge <?php echo $is_manager ? 'is-manager' : ($is_agent ? 'is-agent' : ''); ?>"><?php echo esc_html($role_label); ?></span><?php endforeach; ?><?php if (!$role_labels): ?><span class="hcp-role-badge">No role</span><?php endif; ?></div></td>
                                <td>
                                    <?php if ($is_manager): ?>
                                        <strong><?php echo number_format_i18n(count($reports)); ?> direct reports</strong>
                                    <?php elseif ($is_agent): ?>
                                        <strong><?php echo $manager_user ? esc_html($manager_user->display_name ?: $manager_user->user_login) : 'Administrator fallback'; ?></strong>
                                    <?php else: ?>
                                        <span class="hcp-wp-user-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html($registered); ?></td>
                                <td>
                                    <?php if (!$can_change_support_role): ?>
                                        <span class="hcp-wp-user-muted"><?php echo $is_protected_user ? 'Protected WordPress account' : '—'; ?></span>
                                    <?php elseif ($is_agent): ?>
                                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hcp-role-action-form">
                                            <input type="hidden" name="action" value="hc_cp_change_staff_role">
                                            <input type="hidden" name="user_id" value="<?php echo $user_id; ?>">
                                            <input type="hidden" name="target_role" value="manager">
                                            <?php wp_nonce_field('hc_cp_change_staff_role'); ?>
                                            <button type="submit" class="hcp-small-button"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i> Promote</button>
                                        </form>
                                    <?php elseif ($is_manager): ?>
                                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hcp-role-action-form hcp-role-demote-form">
                                            <input type="hidden" name="action" value="hc_cp_change_staff_role">
                                            <input type="hidden" name="user_id" value="<?php echo $user_id; ?>">
                                            <input type="hidden" name="target_role" value="agent">
                                            <?php wp_nonce_field('hc_cp_change_staff_role'); ?>
                                            <label><span class="screen-reader-text">Replacement manager for <?php echo esc_attr($user->display_name); ?></span>
                                                <select name="replacement_manager_id" required <?php disabled(!$replacement_options); ?>>
                                                    <option value="">Transfer team to…</option>
                                                    <?php foreach ($replacement_options as $replacement): ?>
                                                        <option value="<?php echo (int) $replacement['id']; ?>"><?php echo esc_html($replacement['name']); ?><?php echo ($replacement['role'] ?? '') === 'administrator' ? ' · Administrator fallback' : ''; ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <button type="submit" class="hcp-small-button" <?php disabled(!$replacement_options); ?>><i class="fa-solid fa-arrow-down" aria-hidden="true"></i> Convert</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="hcp-wp-user-pagination">
                    <span>Showing <?php echo number_format_i18n(($current_page - 1) * $per_page + 1); ?>–<?php echo number_format_i18n(min($total_users, ($current_page - 1) * $per_page + count($users))); ?> of <?php echo number_format_i18n($total_users); ?> users</span>
                    <div>
                        <?php if ($current_page > 1): ?><a href="<?php echo esc_url($page_url($current_page - 1)); ?>"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i> Previous</a><?php endif; ?>
                        <strong>Page <?php echo number_format_i18n($current_page); ?> of <?php echo number_format_i18n($total_pages); ?></strong>
                        <?php if ($current_page < $total_pages): ?><a href="<?php echo esc_url($page_url($current_page + 1)); ?>">Next <i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a><?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </section>

        <section class="hcp-role-explainer-grid">
            <article class="hcp-surface"><span class="hcp-kicker">WORDPRESS ROLE</span><h3>Support Agent</h3><p>Uses the restricted support portal and can work assigned HelpCenter conversations and permitted HCK tickets. No WordPress administration access is granted.</p></article>
            <article class="hcp-surface"><span class="hcp-kicker">WORDPRESS ROLE</span><h3>Support Manager</h3><p>Uses the same restricted support portal with manager capabilities. Team ownership is kept in the existing agent-to-manager relationship table.</p></article>
            <article class="hcp-surface"><span class="hcp-kicker">WORDPRESS ROLE</span><h3>Administrator</h3><p>Remains a separate WordPress role. Administrators are eligible as the fallback manager when no Support Manager exists.</p></article>
        </section>
        <?php
    }

}
