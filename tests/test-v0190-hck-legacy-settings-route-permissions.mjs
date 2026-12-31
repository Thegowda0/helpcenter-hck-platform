import assert from 'node:assert/strict';
import fs from 'node:fs';

const loader = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-loader.php', 'utf8');
const wrapper = fs.readFileSync('helpcenter-hck-platform/hck-ticket/admin/wrapper.php', 'utf8');
const core = fs.readFileSync('helpcenter-hck-platform/hck-ticket/hck-core.php', 'utf8');
const plugin = fs.readFileSync('helpcenter-hck-platform/helpcenter-hck-platform.php', 'utf8');

assert.match(core, /function hck_is_supervisor_user\([\s\S]*?hc_support_manager/,
  'HCK supervisor role is recognized by the shared supervisor predicate');
assert.ok(loader.includes("$legacy_operations_redirect = in_array($page, array('admin-settings','admin-sla'), true);"),
  'only legacy Settings and SLA routes receive the redirect exception');
assert.match(loader, /\$can_access_legacy_operations_redirect\s*=\s*\$legacy_operations_redirect[\s\S]{0,220}hck_is_supervisor_user\(\);/,
  'the exception is limited to users who already qualify as HCK supervisors');
assert.match(loader, /array\('admin-settings','admin-sla'\)[\s\S]{0,180}!current_user_can\('manage_options'\)\s*&&\s*!\$can_access_legacy_operations_redirect/,
  'non-supervisor non-admins are still blocked while supervisors may reach the redirect');
assert.match(wrapper, /if\s*\(\$hck_page\s*===\s*'admin-settings'\)[\s\S]{0,280}wp_safe_redirect\(home_url\(\$settings_target\s*===\s*'email-templates'\s*\?\s*'\/support-operations\/email-templates\/'\s*:\s*'\/support-operations\/general\/'\)\)/,
  'legacy email settings go to Support Operations Email Templates and all other settings go to combined General Settings');
assert.match(wrapper, /if\s*\(\$hck_page\s*===\s*'admin-email-templates'\)[\s\S]{0,160}wp_safe_redirect\(home_url\('\/support-operations\/email-templates\/'\)\)/,
  'the former HCK Email Templates page redirects to the single Support Operations Email Templates page');
assert.ok(!wrapper.includes("home_url('/ticket/admin/email-templates/')"),
  'the former HCK admin Email Templates URL is no longer a destination');
assert.match(wrapper, /if\s*\(\$hck_page\s*===\s*'admin-settings'\s*&&\s*in_array\(\$legacy_hck_settings,\s*array\('r2-storage','cloudflare'\),\s*true\)\)[\s\S]{0,220}wp_safe_redirect\(home_url\('\/support-operations\/configuration\//,
  'legacy R2 and Cloudflare settings reach their direct Configuration pages');
assert.match(wrapper, /\$hck_page\s*===\s*'admin-sla'[\s\S]{0,200}wp_safe_redirect\(home_url\('\/support-operations\/sla\/'\)\)/,
  'the legacy SLA route redirects to its own direct Support Operations page');
assert.match(loader, /array\('admin-team','admin-csat','admin-hub','admin-tickets','admin-customers'\), true\) && !hck_is_supervisor_user\(\)/,
  'other supervisor-only pages retain their existing supervisor check');

const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1];
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1];
assert.ok(header && /^\d+\.\d+\.\d+$/.test(header), 'plugin header contains a semantic version');
assert.equal(runtime, header, 'plugin header and runtime updater version stay aligned');
console.log('PASS: HCK supervisors can reach the legacy Settings/SLA redirect handlers without access to their legacy templates.');
