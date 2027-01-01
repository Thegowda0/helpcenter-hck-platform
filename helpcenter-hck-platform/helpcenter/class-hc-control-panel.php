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
