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
