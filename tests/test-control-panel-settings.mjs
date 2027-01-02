import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';

const read = (file) => fs.readFileSync(path.join(process.cwd(), file), 'utf8');
const shell = read('helpcenter-hck-platform/helpcenter/admin/control-panel.php');
const controlPanel = read('helpcenter-hck-platform/helpcenter/class-hc-control-panel.php');

const settingsStart = shell.indexOf("elseif ($cp_section === 'settings'):");
const settingsEnd = shell.indexOf('<?php else: ?>', settingsStart);
const settingsBranch = settingsStart >= 0 && settingsEnd > settingsStart ? shell.slice(settingsStart, settingsEnd) : '';
assert.ok(settingsBranch, 'Control Panel settings route branch exists');
assert.match(settingsBranch, /HC_Control_Panel::render_settings\(\$cp_subsection\)/,
  'the settings route delegates to a server-rendered settings view');
assert.doesNotMatch(settingsBranch, /Functionality scheduled for Phase/,
  'the settings route no longer shows a phase placeholder');
assert.match(shell, /'general'\s*=>\s*array\(/, 'General settings has a direct route');
assert.match(shell, /'assignment'\s*=>\s*array\(/, 'Assignment settings has a direct route');
assert.match(shell, /'team'\s*=>\s*array\(/, 'Team settings has a direct route');
assert.match(shell, /'availability'\s*=>\s*array\(/, 'Availability settings has a direct route');
assert.match(shell, /'notifications'\s*=>\s*array\(/, 'Notifications settings has a direct route');
assert.match(shell, /'security'\s*=>\s*array\(/, 'Security settings has a direct route');
assert.match(shell, /'advanced'\s*=>\s*array\(/, 'Advanced settings has a direct route');

assert.match(controlPanel, /admin_post_hc_cp_settings_save/,
  'settings saves register a standard WordPress admin-post endpoint');
assert.match(controlPanel, /public static function handle_settings_save\(\)/,
  'settings writes are handled by a dedicated server-side handler');
assert.match(controlPanel, /check_admin_referer\('hc_cp_settings_save_' \. \$section\)/,
  'each settings section has its own nonce validation');
assert.match(controlPanel, /!current_user_can\('manage_options'\)/,
  'settings writes are administrator-only');
assert.match(controlPanel, /public static function render_settings\(\$section\)/,
  'all seven settings pages use one section-aware renderer');
assert.match(controlPanel, /array\('general', 'assignment', 'team', 'availability', 'notifications', 'security', 'advanced'\)/,
  'the renderer recognizes all seven published settings pages');

assert.match(controlPanel, /SHOW TABLE STATUS WHERE Name = %s/,
  'settings writes verify their existing database table engine');
assert.match(controlPanel, /strtolower\(\(string\) \(\$status->Engine/,
  'settings saves require transactional InnoDB storage');
assert.match(controlPanel, /query\('START TRANSACTION'\)/,
  'settings updates begin a database transaction');
assert.match(controlPanel, /query\('ROLLBACK'\)/,
  'failed settings writes roll back');
assert.match(controlPanel, /query\('COMMIT'\)/,
  'settings saves require commit confirmation');
assert.match(controlPanel, /SELECT setting_value FROM \{\$table\} WHERE setting_key=%s LIMIT 1/,
  'settings writes read back each saved value for verification');
assert.match(controlPanel, /wp_cache_delete\('hck_setting_'/,
  'HCK settings cache is invalidated after a verified save');

assert.match(controlPanel, /hc_ai_support_assignment_strategy/,
  'assignment settings reuse the existing HelpCenter routing strategy key');
assert.match(controlPanel, /hc_ai_support_auto_assign_enabled/,
  'HelpCenter automatic assignment has its own setting');
assert.match(controlPanel, /hck_auto_assign_enabled/,
  'HCK automatic assignment remains separate');
assert.match(controlPanel, /hck_default_agent_capacity/,
  'HCK has its own global ticket-capacity default, separate from HelpCenter');
assert.match(controlPanel, /hck_default_ticket_capacity/,
  'Assignment Settings lets an administrator edit the HCK global ticket-capacity default');
assert.match(controlPanel, /hc_ai_support_handoff_policy/,
  'the existing HelpCenter handoff policy is configurable');
assert.match(controlPanel, /queue_aging_interval_minutes/,
  'queue aging uses the current supported interval setting');
assert.match(controlPanel, /cooldown_minutes/,
  'shared availability cooldown is configurable independently from product capacity');
assert.equal((controlPanel.match(/render_settings_form_open\('general'\)/g) || []).length, 1,
  'General settings use one complete form so a save cannot blank fields from the other General card');
assert.match(controlPanel, /settings_post_checkbox\('queue_aging_enabled'\)/,
  'an unchecked queue-aging switch is saved explicitly as disabled');

assert.match(controlPanel, /hc_ai_support_notifications_enabled/,
  'shared message sound notifications remain configurable');
assert.match(controlPanel, /hc_ai_support_browser_notifications/,
  'browser notifications remain independently configurable');
assert.match(controlPanel, /hck_email_notifications/,
  'HCK ticket email notifications remain a separate setting');
assert.match(controlPanel, /hc_ai_escalation_recipients/,
  'HelpCenter follow-up notification recipients remain configurable');
assert.match(controlPanel, /is_email\(\$email\)/,
  'notification recipient addresses are validated');

assert.match(controlPanel, /hc_ai_support_media_enabled/,
  'HelpCenter conversation file sharing has an explicit master setting');
assert.match(controlPanel, /hck_max_attachment_size/,
  'HCK attachment size remains a separate setting');
assert.match(controlPanel, /hck_allowed_file_types/,
  'HCK allowed extensions remain configurable');
assert.match(controlPanel, /hck_blocked_extensions/,
  'blocked/executable extensions are filtered out of the saved allow-list');
assert.match(controlPanel, /hc_ai_support_attachment_retention_days/,
  'HelpCenter private attachment retention uses its existing setting');
assert.match(controlPanel, /hc_ai_attachment_cleanup_daily/,
  'the existing private attachment cleanup schedule is refreshed after security changes');

assert.match(controlPanel, /hck_auto_close_enabled/,
  'advanced settings use the existing HCK automatic close option');
assert.match(controlPanel, /hck_reopen_window_days/,
  'the HCK reopen window remains stored in its existing WordPress option');

assert.match(controlPanel, /private static function render_settings_team\(\)/,
  'Team settings explain existing mandatory manager ownership and link to manager controls');
assert.match(controlPanel, /teams-and-management\/managers/,
  'Team settings link to the existing manager directory');
assert.match(controlPanel, /private static function render_settings_availability\(\)/,
  'Availability settings read the existing live presence data');
assert.match(controlPanel, /is_presence_fresh|fresh \(35 seconds\)/,
  'Availability settings explain the existing heartbeat freshness rule');
assert.match(controlPanel, /control-panel\/agent-directory/,
  'Availability settings link to the live Agent Directory for per-agent changes');

assert.doesNotMatch(controlPanel, /admin-ajax\.php|XMLHttpRequest|\bfetch\s*\(/i,
  'Control Panel settings navigation and save forms do not make browser-side AJAX requests');
assert.match(controlPanel, /wp_ajax_hc_cp_agent_snapshot/,
  'the only AJAX handler is the read-only Agent Directory snapshot');
assert.doesNotMatch(controlPanel, /wp_ajax_hc_cp_(?:settings|create|delete|change|assign)/i,
  'settings and account mutations remain nonce-protected POST workflows');
assert.doesNotMatch(settingsBranch, /hcOpsAblyForm|hcSettingsForm|hckSettingsForm/,
  'the Control Panel does not embed old AJAX forms from the legacy settings screens');

assert.match(controlPanel, /private static function control_panel_write_setting_values\(\$helpcenter_values = array\(\), \$hck_values = array\(\), \$option_values = array\(\)\)/,
  'existing WordPress options can join the same settings transaction');
assert.match(controlPanel, /\$tables\['options'\] = \$wpdb->options/,
  'the existing WordPress options table is included only when needed');
assert.match(controlPanel, /SELECT option_id FROM \{\$table\} WHERE option_name=%s LIMIT 1/,
  'option writes update the existing option rather than creating a parallel setting');
assert.match(controlPanel, /SELECT option_value FROM \{\$table\} WHERE option_name=%s LIMIT 1/,
  'WordPress option writes are read back directly from the database');
assert.match(controlPanel, /wp_cache_delete\('alloptions', 'options'\)/,
  'WordPress all-options cache is invalidated after a committed option write');
assert.match(controlPanel, /wp_cache_delete\('notoptions', 'options'\)/,
  'WordPress negative option cache is invalidated when a missing option is inserted');
assert.match(controlPanel, /control_panel_write_setting_values\(\$helpcenter, \$hck, \$options\)/,
  'the Advanced page saves the HCK reopen-window option inside the same transaction');
assert.doesNotMatch(controlPanel, /update_option\(\$option_key, \$option_value\)/,
  'the Advanced page no longer writes the WordPress option after the settings transaction commits');
assert.match(controlPanel, /if \(!is_scalar\(\$_POST\[\$key\]\)\) return ''/,
  'array/object values in settings fields are rejected safely instead of causing PHP type errors');
assert.match(controlPanel, /is_scalar\(\$_POST\['settings_section'\]\)/,
  'the submitted settings section is checked as a scalar before sanitization');

console.log('PASS: Control Panel settings routes, existing setting stores, safe saves and per-section controls');
