import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';

const read = relative => fs.readFileSync(path.join(process.cwd(), relative), 'utf8');
const root = 'helpcenter-hck-platform/';
const docs = read(root + 'helpcenter/class-hc-documentation.php');
const page = read(root + 'helpcenter/admin/documentation.php');
const rewrite = read(root + 'helpcenter/class-hc-rewrite.php');
const boot = read(root + 'helpcenter/helpcenter.php');
const wrapper = read(root + 'helpcenter/admin/wrapper.php');
const operations = read(root + 'helpcenter/admin/operations-console.php');

assert.match(docs, /final class HC_Documentation/);
assert.match(docs, /public static function help_icon/);
assert.match(docs, /public static function api_inventory/);
assert.match(docs, /get_declared_classes\(\)/);
assert.match(docs, /get_defined_functions\(\)/);
for (const topic of ['start-here','architecture','indexing','reindex-unindex','vector-audit','rag','bot-customization','support-operations','agents','queues','agent-desk','realtime','notifications','hck-tickets','sla','cloudflare','attachments','security','troubleshooting','documentation-maintenance','developer-reference']) {
  assert.ok(docs.includes("'id'=>'" + topic + "'"), 'documentation topic exists: ' + topic);
}
assert.ok(rewrite.includes("add_rewrite_rule('^helpcenter/admin/documentation/?$'"), 'documentation route is registered');
assert.ok(rewrite.includes("hc_support_command_rewrite_version') !== '0.1.23'"), 'existing sites refresh rewrite rules');
assert.ok(boot.includes("'class-hc-documentation.php'"), 'documentation registry loads during HelpCenter bootstrap');
assert.ok(boot.includes("'admin-documentation'"), 'documentation route is protected as an admin page');
assert.ok(wrapper.includes("'admin-documentation' => 'documentation.php'"), 'documentation template is mapped');
assert.ok(wrapper.includes('HC_Documentation::help_icon'), 'admin shell exposes contextual help');
assert.ok(page.includes('hcDocSearch') && page.includes('hc-doc-api-group'), 'documentation page has search and technical API inventory');
assert.ok(operations.includes('/helpcenter/admin/documentation/'), 'Support Operations links to documentation');
assert.ok(operations.includes('HC_Documentation::help_icon("support-operations"'), 'Support Operations has contextual help');
console.log('PASS: documentation route, guide registry, contextual help and live PHP API inventory are wired');
