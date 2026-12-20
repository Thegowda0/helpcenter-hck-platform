import assert from 'node:assert/strict';
import fs from 'node:fs';

const wrapper = fs.readFileSync('helpcenter-hck-platform/helpcenter/admin/wrapper.php', 'utf8');
const admin = fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-admin.php', 'utf8');
const plugin = fs.readFileSync('helpcenter-hck-platform/helpcenter-hck-platform.php', 'utf8');

assert.match(wrapper, /'id'\s*=>\s*'support-command-center'[\s\S]{0,180}'label'\s*=>\s*'Support Overview'/,
  'Support Overview retains its registered sidebar item ID');
assert.ok(wrapper.includes("if ($item['id'] === 'support-command-center') $badge = $counts['support'];"),
  'support count lookup matches the registered menu item ID');
assert.ok(wrapper.includes("array('knowledge-base','support-command-center')"),
  'support count badge rendering includes the registered menu item ID');
assert.match(admin, /'support'\s*=>\s*\$support_exists\s*\?/,
  'the HelpCenter admin count provider exposes the support queue count');
assert.match(wrapper, /\$badge_title\s*=\s*number_format_i18n\(\$badge\)/,
  'the sidebar renders an accessible localized count label');
const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1];
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1];
assert.ok(header && /^\d+\.\d+\.\d+$/.test(header), 'plugin header contains a semantic version');
assert.equal(runtime, header, 'plugin header and runtime updater version stay aligned');
console.log('PASS: HelpCenter Support Overview displays its queued support count.');
