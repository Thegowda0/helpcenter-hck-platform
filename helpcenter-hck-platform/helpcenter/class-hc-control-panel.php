<?php
/**
 * Server-rendered Control Panel account and role workflows.
 *
 * Every write is a nonce-protected admin-post request. This class does not
 * register AJAX endpoints or create a second staff-account store.
 */
if (!defined('ABSPATH')) exit;

final class HC_Control_Panel {
    public static function register() {
        add_action('admin_post_hc_cp_create_agent', array(__CLASS__, 'handle_create_agent'));
        add_action('admin_post_hc_cp_create_manager', array(__CLASS__, 'handle_create_manager'));
        add_action('admin_post_hc_cp_change_staff_role', array(__CLASS__, 'handle_change_staff_role'));
        add_action('admin_post_hc_cp_assign_agent_manager', array(__CLASS__, 'handle_assign_agent_manager'));
        add_action('admin_post_hc_cp_agent_action', array(__CLASS__, 'handle_agent_action'));
        add_action('admin_post_hc_cp_settings_save', array(__CLASS__, 'handle_settings_save'));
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
            self::set_flash('users-and-roles', 'error', 'Enter a manager name and a unique, valid work email.');
            self::redirect('users-and-roles');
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
            self::set_flash('users-and-roles', 'error', 'The login ID is invalid or already in use. Choose another login ID.');
            self::redirect('users-and-roles');
        }

        if (!get_role('hc_support_manager')) {
            self::set_flash('users-and-roles', 'error', 'The HelpCenter Support Manager role is not available. No account was created.');
            self::redirect('users-and-roles');
        }

        $user_id = wp_insert_user(array(
            'user_login' => $login,
            'user_email' => $email,
            'display_name' => $name,
            'user_pass' => wp_generate_password(32, true, true),
            'role' => 'hc_support_manager',
        ));
        if (is_wp_error($user_id)) {
            self::set_flash('users-and-roles', 'error', $user_id->get_error_message());
            self::redirect('users-and-roles');
        }

        // Let WordPress send its normal one-time account setup link; no password
        // is displayed in a URL or copied into the administrator's browser.
        if (function_exists('wp_new_user_notification')) {
            wp_new_user_notification($user_id, null, 'user');
        }
        self::set_flash('users-and-roles', 'success', 'Support manager account created. WordPress account setup email has been triggered.');
        self::redirect('users-and-roles');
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
        if (!in_array($task, array('availability', 'capacity', 'hck_capacity', 'queue'), true)) return false;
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
                $reason = sanitize_text_field(wp_unslash($_POST['reason'] ?? ''));
                $expires_at = sanitize_text_field(wp_unslash($_POST['expires_at'] ?? ''));
                $result = HC_Agent_Team_Management::update_queue_participation(
                    $agent_id, $product, $excluded, $reason, $expires_at, get_current_user_id()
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
        <div class="hcp-directory-toolbar">
            <div><span class="hcp-kicker">SUPPORT TEAM</span><h2><?php echo count($agents); ?> agent<?php echo count($agents) === 1 ? '' : 's'; ?></h2><p>HelpCenter and HCK workload are displayed separately. Queue exclusion never changes availability or existing assignments.</p></div>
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
            <div class="hcp-empty-state">No agents match these filters. Clear the filters or check the manager assignment and queue settings.</div>
        <?php else: ?>
            <div class="hcp-agent-card-grid">
                <?php foreach ($agents as $agent):
                    $id = absint($agent['id']);
                    $hc_queue = $agent['queue']['helpcenter'] ?? array();
                    $hck_queue = $agent['queue']['hck'] ?? array();
                    $hc_text = !empty($agent['helpcenter_workload_available']) ? (int) $agent['helpcenter_active'] . ' / ' . (int) $agent['helpcenter_capacity'] : 'Unavailable';
                    $hck_text = !empty($agent['hck_workload_available']) ? (int) $agent['hck_active'] . ' / ' . (int) $agent['hck_capacity'] : 'Unavailable';
                ?>
                    <article class="hcp-agent-card">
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
    }

    private static function render_agent_directory_profile($agent, $is_admin, $manager_options) {
        $id = absint($agent['id']);
        $hc_queue = $agent['queue']['helpcenter'] ?? array();
        $hck_queue = $agent['queue']['hck'] ?? array();
        $hc_capacity = is_numeric($agent['helpcenter_capacity'] ?? null) ? (int) $agent['helpcenter_capacity'] : 1;
        $hck_capacity = is_numeric($agent['hck_capacity'] ?? null) ? (int) $agent['hck_capacity'] : 15;
        ?>
        <div class="hcp-directory-toolbar">
            <div><a class="hcp-home-link" href="<?php echo esc_url(home_url('/control-panel/agent-directory/')); ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to Agent Directory</a><span class="hcp-kicker">AGENT PROFILE</span><h2><?php echo esc_html($agent['name']); ?></h2><p><?php echo esc_html($agent['email']); ?> · <?php echo esc_html($agent['login']); ?></p></div>
            <span class="hcp-presence-pill <?php echo !empty($agent['online']) ? 'is-online' : 'is-offline'; ?>"><?php echo !empty($agent['online']) ? 'Online' : 'Offline'; ?></span>
        </div>
        <div class="hcp-role-summary">
            <article><span>HelpCenter active / capacity</span><strong><?php echo esc_html(!empty($agent['helpcenter_workload_available']) ? (int) $agent['helpcenter_active'] . ' / ' . $hc_capacity : 'Unavailable'); ?></strong><small>HelpCenter conversation workload only</small></article>
            <article><span>HCK active / capacity</span><strong><?php echo esc_html(!empty($agent['hck_workload_available']) ? (int) $agent['hck_active'] . ' / ' . $hck_capacity : 'Unavailable'); ?></strong><small>HCK Ticket workload only</small></article>
            <article><span>Manager</span><strong><?php echo esc_html($agent['manager_name'] ?: 'Administrator fallback'); ?></strong><small>One manager relationship per agent</small></article>
        </div>

        <div class="hcp-agent-manage-grid">
            <section class="hcp-form-card">
                <h3>Availability &amp; Session</h3>
                <p>Availability is separate from queue participation. Existing assignments remain with this agent when a queue is excluded.</p>
                <div class="hcp-form-foot">
                    <span>Current status: <strong><?php echo !empty($agent['online']) ? 'Online' : 'Offline'; ?></strong></span>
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
                    <label><span>HelpCenter conversation capacity</span><input type="number" name="capacity" min="1" max="500" step="1" value="<?php echo $hc_capacity; ?>" required><small>Does not change HCK Ticket capacity.</small></label>
                    <button type="submit" class="hcp-small-button">Save HelpCenter Limit</button>
                </form>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hcp-standard-form hcp-capacity-form">
                    <input type="hidden" name="action" value="hc_cp_agent_action"><input type="hidden" name="agent_id" value="<?php echo $id; ?>"><input type="hidden" name="task" value="hck_capacity">
                    <?php wp_nonce_field('hc_cp_agent_action'); ?>
                    <label><span>HCK Ticket capacity</span><input type="number" name="capacity" min="1" max="500" step="1" value="<?php echo $hck_capacity; ?>" required><small>Does not change HelpCenter conversation capacity.</small></label>
                    <button type="submit" class="hcp-small-button">Save HCK Limit</button>
                </form>
            </section>

            <section class="hcp-form-card">
                <h3>Queue Participation</h3>
                <p>Excluding an agent prevents new automatic assignments for that product, but does not change availability or existing work.</p>
                <?php foreach (array('helpcenter'=>'HelpCenter','hck'=>'HCK Ticket') as $product => $label):
                    $state = $product === 'helpcenter' ? $hc_queue : $hck_queue;
                ?>
                    <div class="hcp-queue-editor">
                        <div><strong><?php echo esc_html($label); ?></strong><small><?php echo !empty($state['excluded']) ? 'Excluded from new assignments' : 'Included in automatic assignment'; ?><?php if (!empty($state['expires_at'])) echo ' · Until ' . esc_html($state['expires_at']); ?></small></div>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hcp-standard-form">
                            <input type="hidden" name="action" value="hc_cp_agent_action"><input type="hidden" name="agent_id" value="<?php echo $id; ?>"><input type="hidden" name="task" value="queue"><input type="hidden" name="product" value="<?php echo esc_attr($product); ?>">
                            <?php wp_nonce_field('hc_cp_agent_action'); ?>
                            <label><span>Participation</span><select name="excluded"><option value="0" <?php selected(empty($state['excluded'])); ?>>Include in queue</option><option value="1" <?php selected(!empty($state['excluded'])); ?>>Exclude from queue</option></select></label>
                            <label><span>Reason (optional)</span><input type="text" name="reason" maxlength="240" value="<?php echo esc_attr((string) ($state['reason'] ?? '')); ?>"></label>
                            <label><span>Expiry (optional)</span><input type="datetime-local" name="expires_at" value="<?php echo !empty($state['expires_at']) ? esc_attr(mysql2date('Y-m-d\\TH:i', $state['expires_at'])) : ''; ?>"><small>Leave blank for permanent exclusion until manually re-enabled.</small></label>
                            <button type="submit" class="hcp-small-button"><?php echo !empty($state['excluded']) ? 'Save Queue State' : 'Update Queue State'; ?></button>
                        </form>
                    </div>
                <?php endforeach; ?>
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
        $summary = array(
            'agents' => count((array) $agents),
            'online' => 0,
            'offline' => 0,
            'excluded_helpcenter' => 0,
            'excluded_hck' => 0,
            'helpcenter' => array('active' => 0, 'capacity' => 0, 'measured' => 0, 'unknown' => 0, 'resolved' => 0),
            'hck' => array('active' => 0, 'capacity' => 0, 'measured' => 0, 'unknown' => 0, 'resolved' => 0),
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
            }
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
            <section class="hcp-surface"><h3>No manager teams found</h3><p>Create a Support Manager account in Users &amp; Roles, or assign a Support Agent to the administrator fallback.</p><?php if (current_user_can('manage_options')): ?><a class="hcp-primary-button" href="<?php echo esc_url(home_url('/control-panel/users-and-roles/')); ?>">Open Users &amp; Roles</a><?php endif; ?></section>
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
                            <a class="hcp-small-button" href="<?php echo esc_url(home_url('/control-panel/teams-and-management/workload/?manager_id=' . $manager_id)); ?>">Manage Workload</a>
                            <a class="hcp-text-link" href="<?php echo esc_url(home_url('/control-panel/teams-and-management/performance/?manager_id=' . $manager_id)); ?>">View Team Performance</a>
                        </footer>
                    </article>
                <?php endforeach; ?>
            </div>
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
            <div class="hcp-section-heading"><div><h3>Team workload and outcomes</h3><p>Counts are read from existing HelpCenter and HCK records. Resolved totals are operational counts, not a quality or SLA score.</p></div></div>
            <?php if (!$rows): ?><p class="hcp-empty-state">No teams match this filter.</p><?php else: ?>
                <div class="hcp-table-wrap">
                    <table class="hcp-team-table">
                        <thead><tr><th>Team</th><th>Agents</th><th>Online</th><th>HelpCenter active</th><th>HelpCenter resolved</th><th>HCK active</th><th>HCK resolved</th><th>Queue exclusions</th></tr></thead>
                        <tbody>
                        <?php foreach ($rows as $row):
                            $m = $row['manager']; $s = $row['summary'];
                        ?>
                            <tr>
                                <td><strong><?php echo esc_html($m['name']); ?></strong><small><?php echo ($m['role'] ?? '') === 'administrator' ? 'Administrator fallback' : 'Support Manager'; ?></small></td>
                                <td><?php echo (int) $s['agents']; ?></td><td><?php echo (int) $s['online']; ?> / <?php echo (int) $s['agents']; ?></td>
                                <td><?php echo (int) $s['helpcenter']['active']; ?><?php if ($s['helpcenter']['unknown']): ?><small>Some capacity/workload data unavailable</small><?php endif; ?></td>
                                <td><?php echo (int) $s['helpcenter']['resolved']; ?></td>
                                <td><?php echo (int) $s['hck']['active']; ?><?php if ($s['hck']['unknown']): ?><small>Some capacity/workload data unavailable</small><?php endif; ?></td>
                                <td><?php echo (int) $s['hck']['resolved']; ?></td>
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

    private static function control_panel_write_setting_values($helpcenter_values = array(), $hck_values = array()) {
        global $wpdb;
        $helpcenter_values = is_array($helpcenter_values) ? $helpcenter_values : array();
        $hck_values = is_array($hck_values) ? $hck_values : array();
        $tables = array();
        if ($helpcenter_values) $tables['helpcenter'] = $wpdb->prefix . 'hc_settings';
        if ($hck_values) $tables['hck'] = $wpdb->prefix . 'hck_ticket_settings';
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
        if ($wpdb->query('COMMIT') === false) {
            error_log('[Control Panel] Settings transaction commit could not be confirmed: ' . $wpdb->last_error);
            $wpdb->query('ROLLBACK');
            return new WP_Error('settings_commit_failed', 'The database could not confirm the settings save. Reload and verify the values before retrying.');
        }

        foreach (array_keys($hck_values) as $key) {
            wp_cache_delete('hck_setting_' . sanitize_key($key), 'hck');
        }
        return true;
    }

    private static function settings_post_value($key, $default = '') {
        return isset($_POST[$key]) ? wp_unslash($_POST[$key]) : $default;
    }

    private static function settings_post_checkbox($key) {
        return isset($_POST[$key]) && (string) wp_unslash($_POST[$key]) === '1' ? '1' : '0';
    }

    public static function handle_settings_save() {
        if (!is_user_logged_in() || !current_user_can('manage_options')) {
            wp_die('<h1>Administrator access required</h1><p>Only a site administrator can change Control Panel settings.</p>', 'Administrator access required', array('response' => 403));
        }

        $section = sanitize_key(wp_unslash($_POST['settings_section'] ?? ''));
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
            $queue_aging = (string) self::settings_post_value('queue_aging_enabled', '');
            $queue_interval = absint(self::settings_post_value('queue_aging_interval_minutes', 30));
            $cooldown = absint(self::settings_post_value('cooldown_minutes', 7));
            $handoff_timeout = absint(self::settings_post_value('handoff_timeout_minutes', 5));
            $default_capacity = absint(self::settings_post_value('default_workload_capacity', 1));
            $hc_auto = self::settings_post_checkbox('helpcenter_auto_assign');
            $hck_auto = self::settings_post_checkbox('hck_auto_assign');
            $handoff_policy = sanitize_key(self::settings_post_value('handoff_policy', 'timeout'));
            if (!in_array($strategy, array('lowest_count', 'capacity_balanced', 'capacity_performance'), true)
                || !in_array($queue_aging, array('0', '1'), true)
                || $queue_interval < 1 || $queue_interval > 1440
                || $cooldown > 240
                || $handoff_timeout < 1 || $handoff_timeout > 60
                || $default_capacity < 1 || $default_capacity > 500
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
            $hck = array('hck_auto_assign_enabled' => $hck_auto);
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

        $saved = self::control_panel_write_setting_values($helpcenter, $hck);
        if (is_wp_error($saved)) {
            self::set_flash('settings-' . $section, 'error', $saved->get_error_message());
            self::redirect('settings/' . $section);
        }
        foreach ($options as $option_key => $option_value) {
            update_option($option_key, $option_value);
            if ((string) get_option($option_key, '') !== (string) $option_value) {
                self::set_flash('settings-' . $section, 'error', 'The settings table saved, but the WordPress option ' . $option_key . ' could not be verified.');
                self::redirect('settings/' . $section);
            }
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
        <section class="hcp-settings-grid">
            <article class="hcp-settings-card"><div class="hcp-settings-card-head"><span class="hcp-settings-icon"><i class="fa-solid fa-building" aria-hidden="true"></i></span><div><h3>HCK Support Center identity</h3><p>Public ticket-center title and accent colour.</p></div></div>
                <?php self::render_settings_form_open('general'); ?>
                <label><span>Support Center title</span><input type="text" name="hck_site_title" maxlength="120" value="<?php echo esc_attr($hck_title); ?>" required></label>
                <label><span>Primary colour</span><input type="color" name="hck_primary_color" value="<?php echo esc_attr($hck_color); ?>" required></label>
                <div class="hcp-settings-card-foot"><span>Changes affect HCK customer-facing branding only.</span><button type="submit" class="hcp-small-button">Save branding</button></div>
                <?php echo '</form>'; ?>
            </article>
            <article class="hcp-settings-card"><div class="hcp-settings-card-head"><span class="hcp-settings-icon"><i class="fa-solid fa-comments" aria-hidden="true"></i></span><div><h3>HelpCenter agent context</h3><p>Controls how much AI conversation context appears in assigned support tickets.</p></div></div>
                <?php self::render_settings_form_open('general'); ?>
                <label class="hcp-settings-switch"><input type="checkbox" name="hc_ai_support_show_ai_history" value="1" <?php checked($hc_history, '1'); ?>><span><strong>Show AI conversation history</strong><small>Allow assigned agents to review the complete AI conversation when handling a human handoff.</small></span></label>
                <label><span>Realtime fallback polling</span><select name="hc_ai_support_poll_seconds"><?php for ($n=1; $n<=3; $n++): ?><option value="<?php echo $n; ?>" <?php selected($hc_poll, $n); ?>>Every <?php echo $n; ?> second<?php echo $n===1?'':'s'; ?></option><?php endfor; ?></select><small>Used only when Ably realtime delivery is disconnected.</small></label>
                <div class="hcp-settings-card-foot"><span>Does not change Ably configuration or ticket ownership.</span><button type="submit" class="hcp-small-button">Save HelpCenter settings</button></div>
                <?php echo '</form>'; ?>
            </article>
        </section>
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
            <div class="hcp-settings-card-head"><span class="hcp-settings-icon"><i class="fa-solid fa-clock" aria-hidden="true"></i></span><div><h3>Handoff and capacity defaults</h3><p>Set when a HelpCenter handoff becomes a follow-up and the default HelpCenter agent limit.</p></div></div>
            <div class="hcp-settings-two-col">
                <label><span>Handoff policy</span><select name="handoff_policy"><option value="timeout" <?php selected($handoff_policy, 'timeout'); ?>>Create follow-up after timeout</option><option value="wait_assignment" <?php selected($handoff_policy, 'wait_assignment'); ?>>Wait until an agent is assigned</option></select></label>
                <label><span>Handoff timeout (minutes)</span><input type="number" name="handoff_timeout_minutes" min="1" max="60" value="<?php echo $handoff_timeout; ?>" required><small>Only used by the timeout policy.</small></label>
                <label><span>Default HelpCenter conversation capacity</span><input type="number" name="default_workload_capacity" min="1" max="500" value="<?php echo $default_capacity; ?>" required><small>HCK Ticket capacity remains independently configured.</small></label>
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
                <div><h3>Create a Support Agent</h3><p>Create one restricted support account and assign it to exactly one manager. Manager creation and role changes live in Users &amp; Roles.</p></div>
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
        $agents = get_users(array(
            'role' => 'hc_support_agent',
            'orderby' => 'display_name',
            'order' => 'ASC',
            'number' => 1000,
        ));
        $managers = get_users(array(
            'role' => 'hc_support_manager',
            'orderby' => 'display_name',
            'order' => 'ASC',
            'number' => 500,
        ));
        $staff = array_merge((array) $managers, (array) $agents);
        usort($staff, function($a, $b) {
            return strcasecmp((string) ($a->display_name ?: $a->user_login), (string) ($b->display_name ?: $b->user_login));
        });
        $staff_ids = array_map('absint', wp_list_pluck($staff, 'ID'));
        $manager_map = class_exists('HC_Agent_Team_Management')
            ? HC_Agent_Team_Management::manager_assignments_for_users($staff_ids)
            : array();
        ?>
        <div class="hcp-role-summary">
            <article><span>Support Managers</span><strong><?php echo count($managers); ?></strong><small>Can manage their support team</small></article>
            <article><span>Support Agents</span><strong><?php echo count($agents); ?></strong><small>Restricted support workspace accounts</small></article>
            <article><span>Manager assignment</span><strong><?php echo count($agents); ?>/<?php echo count($agents); ?></strong><small>Every existing agent is assigned or has an administrator fallback</small></article>
        </div>

        <section class="hcp-form-card hcp-manager-create-card">
            <div class="hcp-form-heading">
                <span class="hcp-form-icon"><i class="fa-solid fa-user-tie" aria-hidden="true"></i></span>
                <div><h3>Create a Support Manager</h3><p>Managers are normal WordPress users with the restricted Support Manager role. This does not grant WordPress administrator access.</p></div>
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
                    <span><i class="fa-solid fa-envelope" aria-hidden="true"></i> WordPress sends the new manager a one-time account setup email.</span>
                    <button type="submit" class="hcp-primary-button"><i class="fa-solid fa-user-plus" aria-hidden="true"></i> Create Manager</button>
                </div>
            </form>
        </section>

        <section class="hcp-surface hcp-role-directory">
            <div class="hcp-role-directory-head">
                <div><h3>WordPress Support Users &amp; Roles</h3><p>Only dedicated Support Agent and Support Manager accounts can be changed here. Administrator accounts remain separate and are never demoted by these controls.</p></div>
                <span class="hcp-status-pill"><i></i> <?php echo count($staff); ?> staff accounts</span>
            </div>
            <?php if (!$staff): ?>
                <p class="hcp-empty-state">No dedicated Support Agent or Support Manager accounts exist yet.</p>
            <?php else: ?>
                <div class="hcp-role-table-wrap">
                    <table class="hcp-role-table">
                        <thead><tr><th>User</th><th>WordPress role</th><th>Manager / team</th><th>Role action</th></tr></thead>
                        <tbody>
                        <?php foreach ($staff as $user):
                            $user_id = (int) $user->ID;
                            $is_manager = in_array('hc_support_manager', (array) $user->roles, true);
                            $manager_id = (int) ($manager_map[$user_id] ?? 0);
                            $manager_user = $manager_id ? get_userdata($manager_id) : false;
                            $reports = $is_manager && class_exists('HC_Agent_Team_Management')
                                ? HC_Agent_Team_Management::agents_for_manager($user_id)
                                : array();
                            $replacement_options = $is_manager && class_exists('HC_Agent_Team_Management')
                                ? HC_Agent_Team_Management::get_manager_options($user_id, true)
                                : array();
                        ?>
                            <tr>
                                <td><strong><?php echo esc_html($user->display_name ?: $user->user_login); ?></strong><small><?php echo esc_html($user->user_email); ?> · @<?php echo esc_html($user->user_login); ?></small></td>
                                <td><span class="hcp-role-badge <?php echo $is_manager ? 'is-manager' : 'is-agent'; ?>"><?php echo $is_manager ? 'Support Manager' : 'Support Agent'; ?></span></td>
                                <td>
                                    <?php if ($is_manager): ?>
                                        <strong><?php echo count($reports); ?> direct reports</strong>
                                    <?php else: ?>
                                        <strong><?php echo $manager_user ? esc_html($manager_user->display_name ?: $manager_user->user_login) : 'Administrator fallback'; ?></strong>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!$is_manager): ?>
                                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="hcp-role-action-form">
                                            <input type="hidden" name="action" value="hc_cp_change_staff_role">
                                            <input type="hidden" name="user_id" value="<?php echo $user_id; ?>">
                                            <input type="hidden" name="target_role" value="manager">
                                            <?php wp_nonce_field('hc_cp_change_staff_role'); ?>
                                            <button type="submit" class="hcp-small-button"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i> Promote to Manager</button>
                                        </form>
                                    <?php else: ?>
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
                                            <button type="submit" class="hcp-small-button" <?php disabled(!$replacement_options); ?>><i class="fa-solid fa-arrow-down" aria-hidden="true"></i> Convert to Agent</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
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
