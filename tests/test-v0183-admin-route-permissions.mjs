import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';

const root = process.cwd();
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');

const helpcenter = read('helpcenter-hck-platform/helpcenter/helpcenter.php');
const liveSupport = read('helpcenter-hck-platform/helpcenter/class-hc-live-support.php');
const hckCore = read('helpcenter-hck-platform/hck-ticket/hck-core.php');
const helpcenterWrapper = read('helpcenter-hck-platform/helpcenter/admin/wrapper.php');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

assert.match(liveSupport, /public static function can_manage\(\)[\s\S]{0,180}hc_manage_ai_escalations/,
  'live support management capability remains available to normal support agents');
const supervisorStart = hckCore.indexOf('function hck_is_supervisor_user(');
const supervisorEnd = hckCore.indexOf('function hck_user_can_view_staff_tickets(', supervisorStart);
const hckSupervisor = supervisorStart >= 0 && supervisorEnd > supervisorStart
  ? hckCore.slice(supervisorStart, supervisorEnd) : '';
assert.ok(supervisorStart >= 0 && supervisorEnd > supervisorStart,
  'the HCK supervisor classifier exists');
assert.doesNotMatch(hckSupervisor, /hc_manage_ai_escalations|hc_agent_portal_access/,
  'the HCK supervisor classifier does not derive supervisor access from HelpCenter-only capabilities');

assert.ok(helpcenter.includes("$legacy_support_operations_route = $page === 'admin-human-support'"),
  'legacy Human Support route is identified before applying access');
assert.ok(helpcenter.includes("($page === 'admin-hub' && sanitize_key(get_query_var('hc_hub')) === 'support-operations')"),
  'legacy Support Operations hub route is included in the same permission check');
assert.ok(helpcenter.includes("&& function_exists('hck_is_supervisor_user')"),
  'legacy support routes use the destination supervisor capability');
assert.ok(helpcenter.includes('&& hck_is_supervisor_user();'),
  'a regular agent is not admitted solely by live-support conversion capability');
assert.match(helpcenter, /if\s*\(in_array\(\$page,\s*\$admin_pages\)[\s\S]{0,180}!\$can_access_legacy_support_operations\)/,
  'the route rejects non-admins who are not Support Operations supervisors');
assert.doesNotMatch(helpcenter, /HC_Live_Support::can_manage\(\)\s*&&\s*\(\$page\s*===\s*'admin-human-support'/,
  'the old broader live-support predicate is not used to authorize the redirected page');

for (const route of [
  ["admin-human-support", "/support-operations/history/helpcenter/"],
  ["admin-hub", "/support-operations/general/"]
]) {
  assert.ok(helpcenterWrapper.includes("$page === '" + route[0] + "'"),
    'legacy admin route remains recognized: ' + route[0]);
  assert.ok(helpcenterWrapper.includes(route[1]),
    'legacy admin route keeps its existing Support Operations destination: ' + route[0]);
}

const headerVersion = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1];
const runtimeVersion = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1];
assert.match(headerVersion || '', /^\d+\.\d+\.\d+$/,
  'plugin header must declare a semantic version');
assert.equal(runtimeVersion, headerVersion, 'plugin header and runtime version stay aligned');

console.log('PASS: legacy HelpCenter support routes now match Support Operations supervisor authorization.');
