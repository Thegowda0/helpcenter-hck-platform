import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';

const read = (file) => fs.readFileSync(path.join(process.cwd(), file), 'utf8');
const shell = read('helpcenter-hck-platform/helpcenter/admin/control-panel.php');
const controlPanel = read('helpcenter-hck-platform/helpcenter/class-hc-control-panel.php');
const portal = read('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php');
const teams = read('helpcenter-hck-platform/helpcenter/class-hc-agent-team-management.php');
const loader = read('helpcenter-hck-platform/helpcenter/helpcenter.php');

assert.ok(shell.includes("HC_Control_Panel::render_create_agent()"),
  'Create Account route must render the server-side agent form');
assert.ok(shell.includes("HC_Control_Panel::render_users_and_roles()"),
  'Users & Roles route must render the server-side staff role manager');
assert.match(shell, /in_array\(\$cp_section, array\('create-account', 'users-and-roles', 'settings'\), true\)[\s\S]{0,180}current_user_can\('manage_options'\)/,
  'staff account creation and role management must remain administrator-only');
assert.match(shell, /\$cp_admin_nav = current_user_can\('manage_options'\)/,
  'manager accounts must not see the administrator navigation group');

assert.match(controlPanel, /add_action\('admin_post_hc_cp_create_agent'/,
  'agent creation must use a normal WordPress admin-post request');
assert.match(controlPanel, /add_action\('admin_post_hc_cp_create_manager'/,
  'manager creation must use a normal WordPress admin-post request');

assert.match(controlPanel, /add_action\('admin_post_hc_cp_update_manager_profile'/,
  'manager profile edits must use a standard WordPress admin-post request');
const managerProfileUpdateStart = controlPanel.indexOf('public static function handle_update_manager_profile()');
const managerProfileUpdateEnd = controlPanel.indexOf('public static function handle_transfer_team_agents()', managerProfileUpdateStart);
const managerProfileUpdate = managerProfileUpdateStart >= 0 && managerProfileUpdateEnd > managerProfileUpdateStart
  ? controlPanel.slice(managerProfileUpdateStart, managerProfileUpdateEnd) : '';
assert.ok(managerProfileUpdate, 'manager profile edit handler exists');
assert.match(managerProfileUpdate, /require_admin\('hc_cp_update_manager_profile'\)/,
  'manager profile edits require administrator access and a valid nonce');
assert.match(managerProfileUpdate, /hc_support_manager/,
  'only Support Manager accounts can be edited from their manager profile');
assert.match(managerProfileUpdate, /email_exists\(\$email\)/,
  'manager email edits reject addresses already owned by another WordPress user');
assert.match(managerProfileUpdate, /strlen\(\$email\) > 100/,
  'manager email edits enforce the WordPress user_email column length');
assert.match(managerProfileUpdate, /wp_update_user\(/,
  'manager name and work email edits update the existing WordPress account');
assert.match(managerProfileUpdate, /get_userdata\(\$manager_id\)/,
  'manager profile edits are read back and verified after saving');
assert.match(managerProfileUpdate, /manager_profile_updated/,
  'manager profile updates are recorded in the existing team audit history');
assert.doesNotMatch(managerProfileUpdate, /'user_login'\\s*=>|'role'\\s*=>/,
  'manager profile edits cannot silently change the login ID or support role');

assert.match(controlPanel, /add_action\('admin_post_hc_cp_change_staff_role'/,
  'role changes must use a normal WordPress admin-post request');
assert.match(controlPanel, /check_admin_referer\(\$nonce_action\)/,
  'all write handlers must verify their WordPress nonce');
assert.match(controlPanel, /current_user_can\('manage_options'\)/,
  'write handlers must require a WordPress administrator');
assert.doesNotMatch(controlPanel, /admin-ajax\.php|XMLHttpRequest|\bfetch\s*\(/i,
  'Control Panel account and role workflows must not make browser-side AJAX requests');
assert.match(controlPanel, /wp_ajax_hc_cp_agent_snapshot/,
  'the only AJAX handler added to Control Panel is the read-only live directory snapshot');
assert.doesNotMatch(controlPanel, /wp_ajax_hc_cp_(?:create|delete|change|assign|settings|role)/i,
  'account creation, deletion, role changes and settings mutations remain on nonce-protected POST routes');
assert.match(controlPanel, /wp_new_user_notification\(\$user_id, null, 'user'\)/,
  'new managers must receive WordPress account setup email');
assert.match(controlPanel, /HC_Agent_Team_Management::change_support_role/,
  'role updates must use the shared manager-transition service');

const createStart = portal.indexOf('public static function create_support_agent_account(');
const createEnd = portal.indexOf('public static function create_agent()', createStart);
assert.ok(createStart >= 0 && createEnd > createStart, 'shared server-side agent account service exists');
const createService = portal.slice(createStart, createEnd);
assert.match(createService, /'role'\s*=>\s*'hc_support_agent'/,
  'Create Account must always create a Support Agent role');
assert.match(createService, /\$manager_id\s*=\s*absint\(\$input\['manager_id'\]/,
  'agent creation must read one required manager ID');
assert.match(createService, /Select an active manager before creating this agent/,
  'agent creation must reject a missing or invalid manager');
assert.match(createService, /HC_Agent_Team_Management::assign_agent/,
  'agent creation must persist the manager relationship before success');
assert.doesNotMatch(createService, /\$input\['account_type'\]/,
  'agent creation must not offer a manager-versus-agent account-type selector');

const ajaxStart = portal.indexOf('public static function create_agent()');
const ajaxEnd = portal.indexOf('/**\n     * Force an agent offline', ajaxStart);
const ajaxWrapper = portal.slice(ajaxStart, ajaxEnd);
assert.match(ajaxWrapper, /self::create_support_agent_account\(\$_POST/,
  'legacy agent creation endpoint must reuse the shared account service');

assert.match(teams, /public static function change_support_role\(/,
  'a reusable role-transition service must exist');
const roleStart = teams.indexOf('public static function change_support_role(');
const roleEnd = teams.indexOf('public static function admin_action()', roleStart);
const roleService = teams.slice(roleStart, roleEnd);
assert.match(roleService, /START TRANSACTION/,
  'manager demotion must transfer the team inside a transaction');
assert.match(roleService, /SELECT agent_id FROM \{\$tables\['teams'\]\} WHERE manager_id=%d/,
  'manager demotion must identify all direct reports');
assert.match(roleService, /manager_id'\s*=>\s*\$replacement/,
  'direct reports must move to the selected replacement manager');
assert.match(roleService, /COMMIT/,
  'manager demotion must commit the team transfer');
assert.match(roleService, /user->remove_role\('hc_support_agent'\)/,
  'promotion must remove only the previous Support Agent role');
assert.match(roleService, /user->add_role\('hc_support_manager'\)/,
  'promotion must add the existing Support Manager role');
assert.match(roleService, /user->remove_role\('hc_support_manager'\)/,
  'demotion must remove only the previous Support Manager role');
assert.match(roleService, /user->add_role\('hc_support_agent'\)/,
  'demotion must add the existing Support Agent role');
assert.doesNotMatch(roleService, /user->set_role\('hc_support_(?:agent|manager)'\)/,
  'support role changes must not erase unrelated WordPress roles or direct user grants');

assert.match(loader, /'class-hc-control-panel\.php'/,
  'Control Panel actions must be loaded by the HelpCenter bootstrap');
assert.match(loader, /HC_Control_Panel::register\(\)/,
  'Control Panel admin-post handlers must be registered during plugin boot');

assert.match(controlPanel, /name="manager_id" required/,
  'Create Account form must require the manager assignment');
assert.match(controlPanel, /name="target_role" value="manager"/,
  'Users & Roles must include a promote-to-manager action');
assert.match(controlPanel, /name="replacement_manager_id" required/,
  'Manager demotion must require selecting a replacement manager');
assert.match(controlPanel, /Administrator accounts remain separate/,
  'role UI must keep administrators separate from support staff roles');

console.log('PASS: Control Panel agent creation, manager creation, WordPress roles and standard POST workflows');
